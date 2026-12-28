<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\GraphTransport;
use App\Domains\Purchasing\Mail\PurchaseOrderMailer;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\Shipments\ShipmentDocument;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Mails a transport order with its PDF to the carrier (Melding: TAK-0088). Nothing is sent automatically. A second mail
 * (for example after a new ETA) needs `resend`, so a double click or a second screen never mails twice.
 */
final class TransportOrderMailer
{
    /** Room kept for the PDF of the transport order itself. */
    private const int OWN_PDF_BYTES = 512 * 1024;

    public function __construct(
        private readonly SupplierDirectory $suppliers,
        private readonly CompanyProfile $profile,
        private readonly AuditLog $audit,
    ) {}

    /**
     * The mail as the screen shows it before sending.
     *
     * @return array{to: string, subject: string, text: string, sent_at: string|null, sent_to: string}
     */
    public function draft(TransportOrder $order): array
    {
        $carrier = $this->suppliers->contact($order->supplier_id);
        $company = $this->profile->get()['name'];
        $contact = $carrier['contact_name'] ?? '';
        $address = ($carrier['order_email'] ?? '') !== '' ? $carrier['order_email'] : ($carrier['email'] ?? '');
        $update = $order->mail_sent_at !== null;
        $quote = $order->kind === TransportOrder::KIND_QUOTE;

        return [
            'to' => (string) $address,
            'subject' => ($quote ? 'Prijsaanvraag transport (geen opdracht) ' : ($update ? 'Gewijzigde transportopdracht ' : 'Transportopdracht ')).$order->number.' - '.$company,
            'text' => implode("\n\n", [
                $contact !== '' ? 'Beste '.$contact.',' : 'Beste relatie,',
                $quote
                    ? 'In de bijlage vindt u prijsaanvraag '.$order->number.'. Dit is een prijsaanvraag en nog geen opdracht. Wilt u ons uw prijs voor dit transport laten weten?'
                    : ($update
                    ? 'Er zijn gegevens gewijzigd (bijvoorbeeld de verwachte aankomst). In de bijlage vindt u de bijgewerkte transportopdracht '.$order->number.'; deze vervangt de eerdere.'
                    : 'In de bijlage vindt u transportopdracht '.$order->number.'. Wilt u de ontvangst en de geplande ophaal- en afleverdatum bevestigen?'),
                "Met vriendelijke groet,\n".$company,
            ]),
            'sent_at' => $order->mail_sent_at?->toIso8601String(),
            'sent_to' => $order->mail_sent_to,
        ];
    }

    /**
     * Sends the order and marks it `verstuurd` (a invoiced order keeps its status).
     */
    public function send(TransportOrder $order, ?string $to, ?string $subject, ?string $text, bool $resend, ?string $actorId): TransportOrder
    {
        return DB::transaction(function () use ($order, $to, $subject, $text, $resend, $actorId): TransportOrder {
            $locked = TransportOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (in_array($locked->status, [TransportOrder::CANCELLED, TransportOrder::QUOTE_NOT_CHOSEN], true)) {
                throw new PurchasingConflict('not_sendable', 'Een geannuleerde transportopdracht kan niet worden verstuurd.');
            }
            if ($locked->mail_sent_at !== null && ! $resend) {
                throw new PurchasingConflict('already_sent', 'Deze transportopdracht is al verstuurd; kies "Opnieuw versturen" om een bijgewerkte opdracht te sturen.');
            }
            $draft = $this->draft($locked);
            $recipients = PurchaseOrderMailer::recipients($to ?? $draft['to']);
            if ($recipients === []) {
                throw new PurchasingConflict('no_address', 'De transporteur heeft geen e-mailadres; vul er een in bij de leverancier of bij het versturen.');
            }
            $bytes = ShipmentDocument::query()->where('shipment_id', $locked->shipment_id)->where('with_transport_order', true)->sum('size');
            if ($locked->shipment_id !== null && $bytes + self::OWN_PDF_BYTES > GraphTransport::MAX_ATTACHMENT_BYTES) {
                throw new PurchasingConflict('attachments_too_large', 'De gekozen documenten zijn samen '.number_format($bytes / 1024 / 1024, 1, ',', '.').' MB. Er kan hoogstens 2,5 MB mee met de mail: zet bij de documenten een vinkje uit of voeg een kleiner bestand toe.');
            }
            $mailSubject = mb_substr(trim((string) preg_replace('/\s+/', ' ', $subject ?? '')), 0, PurchaseOrderMailer::MAX_SUBJECT);
            $mailText = mb_substr(trim($text ?? ''), 0, PurchaseOrderMailer::MAX_TEXT);
            Mail::to($recipients)->queue(new TransportOrderMail($locked->id, $mailSubject !== '' ? $mailSubject : $draft['subject'], $mailText !== '' ? $mailText : $draft['text'], $locked->mail_sent_at?->getTimestamp(), $locked->mail_sent_at === null ? null : $locked->mail_sent_to));
            $locked->forceFill([
                'status' => $locked->status === TransportOrder::CONCEPT ? TransportOrder::SENT : $locked->status,
                'mail_sent_at' => now(), 'mail_sent_to' => mb_substr(implode(', ', $recipients), 0, 400), 'mail_sent_by' => $actorId, 'mail_error' => null,
            ])->save();
            $this->audit->record('purchasing.transport_order_sent', $actorId, ['number' => $locked->number, 'recipients' => count($recipients)]);

            return $locked;
        });
    }
}
