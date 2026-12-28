<?php

namespace App\Domains\Purchasing\Mail;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailPatterns;
use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;
use App\Domains\Purchasing\CustomerOrders\CustomerOrderSource;
use App\Domains\Purchasing\CustomerOrders\DeliveryAddress;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Mails a purchase order with its PDF to the supplier, and the tracking code of the supplier to the customer
 * (Melding: TAK-0022, ADR 0128). Nothing is sent automatically: every mail follows a click.
 *
 * - An ordered (or partly received) order can be mailed; a concept for a customer order is ordered and mailed in one
 *   step ("Goedkeuren en versturen").
 * - A second mail of the same order needs `resend`, so a double click or a second screen never mails twice.
 * - An order for a customer order gets a copy (bcc) to the company address, so it can be found in the own mailbox.
 */
final class PurchaseOrderMailer
{
    public const int MAX_RECIPIENTS = 3;

    public const int MAX_SUBJECT = 200;

    public const int MAX_TEXT = 5000;

    public function __construct(
        private readonly SupplierDirectory $suppliers,
        private readonly CompanyProfile $profile,
        private readonly PurchaseOrders $orders,
        private readonly CustomerOrderSource $customerOrders,
        private readonly AuditLog $audit,
    ) {}

    /**
     * The mail as the screen shows it before sending.
     *
     * @return array{to: string, subject: string, text: string, sent_at: string|null, sent_to: string}
     */
    public function draft(PurchaseOrder $order): array
    {
        $supplier = $this->suppliers->contact($order->supplier_id);
        $company = $this->profile->get()['name'];
        $language = PurchaseOrderLanguage::of($supplier['language'] ?? null, $supplier['country'] ?? null);
        $reference = $order->supplier_reference !== '' ? PurchaseOrderLanguage::text($language, 'reference', ['reference' => $order->supplier_reference]) : '';
        $contact = $supplier['contact_name'] ?? '';
        $delivery = DeliveryAddress::lines($order->delivery_to);
        $values = [
            'aanhef' => $contact !== '' ? PurchaseOrderLanguage::text($language, 'greeting', ['name' => $contact]) : PurchaseOrderLanguage::text($language, 'greeting_fallback'),
            'nummer' => $order->number,
            'referentie' => $reference,
            'afleveradres' => $delivery !== [] ? PurchaseOrderLanguage::text($language, 'delivery')."\n".implode("\n", $delivery) : '',
            'bedrijf' => $company,
        ];
        $text = MailTexts::resolve('purchase_order_'.$language, self::builtIn($language));
        $address = ($supplier['order_email'] ?? '') !== '' ? $supplier['order_email'] : ($supplier['email'] ?? '');

        return [
            'to' => (string) $address,
            'subject' => MailTemplate::subject($text['subject'], $values),
            'text' => implode("\n\n", MailTemplate::paragraphs($text['body'], $values)),
            'sent_at' => $order->mail_sent_at?->toIso8601String(),
            'sent_to' => $order->mail_sent_to,
        ];
    }

    /**
     * The built-in subject and text in a language, with the {fields} of Beheer > Mail-opmaak (Melding: TAK-0408).
     *
     * @return array{subject: string, body: string}
     */
    public static function builtIn(string $language): array
    {
        return [
            'subject' => PurchaseOrderLanguage::text($language, 'subject', ['number' => '{nummer}', 'company' => '{bedrijf}', 'reference' => '{referentie}']),
            'body' => implode("\n\n", [
                '{aanhef}',
                PurchaseOrderLanguage::text($language, 'body', ['number' => '{nummer}', 'reference' => '{referentie}']),
                '{afleveradres}',
                PurchaseOrderLanguage::text($language, 'closing')."\n{bedrijf}",
            ]),
        ];
    }

    /**
     * Sends the order. A concept for a customer order is ordered first, in the same transaction as the mark.
     */
    public function send(PurchaseOrder $order, ?string $to, ?string $subject, ?string $text, bool $resend, ?string $actorId): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $to, $subject, $text, $resend, $actorId): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            $approve = $locked->status === PurchaseOrder::CONCEPT && $locked->web_order_id !== null;
            if (! $approve && ! in_array($locked->status, [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED], true)) {
                throw new PurchasingConflict('not_sendable', PurchasingText::get('mail.not_sendable'));
            }
            if ($locked->mail_sent_at !== null && ! $resend) {
                throw new PurchasingConflict('already_sent', PurchasingText::get('mail.already_sent'));
            }
            if (! PurchaseOrderLine::query()->where('order_id', $locked->id)->exists()) {
                throw new PurchasingConflict('empty', PurchasingText::get('mail.no_lines'));
            }
            $draft = $this->draft($locked);
            $recipients = self::recipients($to ?? $draft['to']);
            if ($recipients === []) {
                throw new PurchasingConflict('no_address', PurchasingText::get('mail.no_address'));
            }
            if ($approve) {
                $locked = $this->orders->place($locked);
            }
            $mailSubject = self::line($subject ?? '', self::MAX_SUBJECT);
            $mailText = mb_substr(trim($text ?? ''), 0, self::MAX_TEXT);
            $mail = Mail::to($recipients);
            $copy = $this->profile->get()['email'];
            if ($locked->web_order_id !== null && preg_match(MailPatterns::ADDRESS, $copy) === 1) {
                $mail->bcc($copy);
            }
            $mail->queue(new PurchaseOrderMail($locked->id, $mailSubject !== '' ? $mailSubject : $draft['subject'], $mailText !== '' ? $mailText : $draft['text'], $locked->mail_sent_at?->getTimestamp(), $locked->mail_sent_at === null ? null : $locked->mail_sent_to));
            $locked->forceFill(['mail_sent_at' => now(), 'mail_sent_to' => mb_substr(implode(', ', $recipients), 0, 400), 'mail_sent_by' => $actorId, 'mail_error' => null])->save();
            $this->audit->record($approve ? 'purchasing.order_approved_sent' : 'purchasing.order_sent', $actorId, ['number' => $locked->number, 'recipients' => count($recipients)]);

            return $locked;
        });
    }

    /**
     * Stores the tracking code of the supplier on an order for a customer order and mails it to the customer, once per
     * code and only when the supplier delivers at the customer.
     *
     * @return array{order: PurchaseOrder, mailed: bool}
     */
    public function setTracking(PurchaseOrder $order, string $code, ?string $actorId): array
    {
        $code = self::line($code, 60);

        return DB::transaction(function () use ($order, $code, $actorId): array {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            $webOrderId = $locked->web_order_id;
            if ($webOrderId === null) {
                throw new PurchasingConflict('not_customer_order', PurchasingText::get('customer_order.not_customer_order'));
            }
            $changed = $code !== $locked->tracking_code;
            $locked->forceFill([
                'tracking_code' => $code,
                'tracking_at' => $code === '' ? null : ($changed ? now() : $locked->tracking_at),
            ])->save();
            $mailed = false;
            // Once per code: the code that was mailed last is kept, so clearing and typing it again mails nothing.
            if ($code !== '' && $code !== $locked->tracking_mailed_code && $locked->delivery_kind === PurchaseOrder::TO_CUSTOMER) {
                $customer = $this->customerOrders->find($webOrderId);
                if ($customer !== null && preg_match(MailPatterns::ADDRESS, $customer['email']) === 1) {
                    $greeting = $customer['name'] !== '' ? PurchasingText::get('mail.greeting', ['name' => $customer['name']]) : PurchasingText::get('mail.greeting_fallback');
                    $text = implode("\n\n", [
                        $greeting,
                        PurchasingText::get('mail.tracking_body', ['number' => $customer['number'], 'code' => $code]),
                        PurchasingText::get('mail.closing')."\n".$this->profile->get()['name'],
                    ]);
                    Mail::to($customer['email'])->queue(new SupplierTrackingMail(PurchasingText::get('mail.tracking_subject', ['number' => $customer['number']]), $text, $locked->id, $code));
                    $locked->forceFill(['tracking_mailed_at' => now(), 'tracking_mailed_code' => $code])->save();
                    $mailed = true;
                }
            }
            $this->audit->record('purchasing.order_tracking', $actorId, ['number' => $locked->number, 'mailed' => $mailed]);

            return ['order' => $locked, 'mailed' => $mailed];
        });
    }

    /**
     * Comma or semicolon separated addresses, at most three; an invalid address refuses the whole list.
     *
     * @return list<string>
     */
    public static function recipients(string $value): array
    {
        $parts = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;]/', $value) ?: []), static fn (string $part): bool => $part !== '')));
        if (count($parts) > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['to' => [PurchasingText::get('mail.bad_address')]]);
        }
        foreach ($parts as $part) {
            if (mb_strlen($part) > 254 || preg_match(MailPatterns::ADDRESS, $part) !== 1) {
                throw ValidationException::withMessages(['to' => [PurchasingText::get('mail.bad_address')]]);
            }
        }

        return $parts;
    }

    /** One line of text: no line breaks, at most `$max` characters. */
    private static function line(string $value, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $value)), 0, $max);
    }
}
