<?php

namespace App\Domains\Dashboard;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Mail\MailAccount;
use App\Domains\Purchasing\Mail\PurchaseOrderMailer;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Quotes\Http\QuoteAccess;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteSender;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\WorkOrders\AppointmentMailer;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Documents whose mail never left (Melding: TAK-0540): the queue gave up and wrote that on the document. They are open
 * tasks for whoever may send that document, and one button sends it again to the same address with the standard text.
 *
 * @phpstan-type Kind array{title: string, table: string, error: string, screen: string, module: string, rights: list<string>, name: string, to: string}
 * @phpstan-type FailedTask array{key: string, title: string, count: int, route: string, items: list<array{label: string, meta: string, route: string, resend: string, to: string}>}
 */
final class FailedMails
{
    private const int LINES = 5;

    /** The address a new mail goes to, as in address() below; the screen names it, because it can differ from the one that failed. */
    private const string SENT_TO = "COALESCE(NULLIF(TRIM(sent_to), ''), customer->>'email', '')";

    /** @var array<string, Kind> */
    private const array KINDS = [
        'offerte' => ['title' => 'Offertes waarvan de mail niet is verstuurd', 'table' => 'quotes', 'error' => 'send_error', 'screen' => '/offertes', 'module' => 'offertes', 'rights' => ['offertes.bewerken', 'offertes.versturen'], 'name' => 'customer_name', 'to' => self::SENT_TO],
        'factuur' => ['title' => 'Facturen waarvan de mail niet is verstuurd', 'table' => 'invoices', 'error' => 'send_error', 'screen' => '/facturen', 'module' => 'facturen', 'rights' => ['facturen.bewerken'], 'name' => 'customer_name', 'to' => self::SENT_TO],
        'bestelling' => ['title' => 'Orderbevestigingen die niet zijn verstuurd', 'table' => 'web_orders', 'error' => 'mail_error', 'screen' => '/bestellingen', 'module' => 'webshop', 'rights' => ['verkooporders.bewerken'], 'name' => 'name', 'to' => 'email'],
        'inkooporder' => ['title' => 'Inkooporders waarvan de mail niet is verstuurd', 'table' => 'purchase_orders', 'error' => 'mail_error', 'screen' => '/inkooporders', 'module' => 'voorraad', 'rights' => ['inkoop.versturen', 'gegevens.inkoopprijzen'], 'name' => '', 'to' => 'mail_sent_to'],
        'werkorder' => ['title' => 'Afspraken waarvan de mail niet is verstuurd', 'table' => 'work_orders', 'error' => 'mail_error', 'screen' => '/werkorders', 'module' => 'werkorders', 'rights' => ['planning.bewerken'], 'name' => 'customer_name', 'to' => self::SENT_TO],
    ];

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly Modules $modules,
        private readonly MailAccount $mail,
        private readonly AuditLog $audit,
        private readonly QuoteBook $quotes,
        private readonly QuoteSender $quoteSender,
        private readonly InvoiceBook $invoices,
        private readonly InvoiceSender $invoiceSender,
        private readonly OrderConfirmations $confirmations,
        private readonly PurchaseOrderMailer $purchaseOrders,
        private readonly AppointmentMailer $appointments,
    ) {}

    /**
     * One task per kind of document with an undelivered mail, newest first.
     *
     * @return list<FailedTask>
     */
    public function tasks(User $user): array
    {
        if (! $this->modules->isOn('dashboard-taken')) {
            return [];
        }
        $tasks = [];
        foreach (self::KINDS as $key => $kind) {
            if (! $this->mayResend($user, $kind)) {
                continue;
            }
            $query = $this->failed($key, $user);
            $count = (clone $query)->count();
            if ($count === 0) {
                continue;
            }
            $items = [];
            foreach ($query->orderByDesc('updated_at')->limit(self::LINES)->selectRaw($kind['to'].' AS mail_to')->addSelect(['id', 'number', ...($kind['name'] === '' ? [] : [$kind['name']])])->get() as $row) {
                $id = Cells::text($row, 'id');
                $name = $kind['name'] === '' ? '' : Cells::text($row, $kind['name']);
                $items[] = ['label' => Cells::text($row, 'number').($name === '' ? '' : ' · '.$name), 'meta' => 'De mail kon niet worden verstuurd', 'route' => $kind['screen'].'/'.$id, 'resend' => $key.'/'.$id, 'to' => trim(Cells::text($row, 'mail_to'))];
            }
            $tasks[] = ['key' => 'mail-'.$key, 'title' => $kind['title'], 'count' => $count, 'route' => $kind['screen'].($key === 'factuur' ? '?status=niet_verstuurd' : ''), 'items' => $items];
        }

        return $tasks;
    }

    /**
     * Sends the mail of one document again, to the address it went to and with the standard text.
     *
     * @throws NotFoundHttpException for a document without a failed mail, or one this user may not send
     * @throws OrderRefused for an order confirmation that cannot be sent
     */
    public function resend(User $user, string $key, string $id): void
    {
        $kind = self::KINDS[$key] ?? throw new NotFoundHttpException;
        if (! $this->mayResend($user, $kind)) {
            throw new NotFoundHttpException;
        }
        if (! $this->mail->credentials()->complete()) {
            throw self::refusal('mail_not_configured', 'E-mail is nog niet ingesteld. Vul eerst de gegevens in bij Beheer > Koppelingen.');
        }
        DB::transaction(function () use ($user, $key, $kind, $id): void {
            // Taking the error first keeps a double click from mailing twice; a refusal below puts it back.
            if ($this->failed($key, $user)->where('id', $id)->update([$kind['error'] => null]) !== 1) {
                throw new NotFoundHttpException;
            }
            match ($key) {
                'offerte' => $this->resendQuote($id, $user),
                'factuur' => $this->resendInvoice($id, $user),
                'bestelling' => $this->confirmations->resend(OrderData::find($id) ?? throw new NotFoundHttpException),
                'inkooporder' => $this->resendPurchaseOrder($id, $user),
                default => $this->resendAppointment($id, $user),
            };
            $this->audit->record('mail_opnieuw_verstuurd', $user->id, ['document' => $key, 'id' => $id]);
        });
    }

    private function resendQuote(string $id, User $user): void
    {
        $quote = $this->quotes->fresh($id);
        $this->quoteSender->send($quote, $this->address($quote->sent_to, $quote->customer['email'] ?? null), null, null, $user);
    }

    private function resendInvoice(string $id, User $user): void
    {
        $invoice = $this->invoices->fresh($id);
        $this->invoiceSender->send($invoice, $this->address($invoice->sent_to, $invoice->customer['email'] ?? null), null, null, $user);
    }

    private function resendPurchaseOrder(string $id, User $user): void
    {
        $order = PurchaseOrder::query()->findOrFail($id);
        $this->purchaseOrders->send($order, $order->mail_sent_to === '' ? null : $order->mail_sent_to, null, null, true, $user->id);
    }

    private function resendAppointment(string $id, User $user): void
    {
        $workOrder = WorkOrder::query()->select(WorkOrder::COLUMNS)->findOrFail($id);
        $this->appointments->send($workOrder, explode(', ', $this->address($workOrder->sent_to, $workOrder->customer['email'] ?? null)), null, null, $user);
    }

    /** The screen shows the message of a refusal only when it has a code. */
    private static function refusal(string $code, string $message): HttpResponseException
    {
        return new HttpResponseException(new JsonResponse(['code' => $code, 'message' => $message], 409));
    }

    private function address(?string $sentTo, mixed $customerEmail): string
    {
        $address = trim((string) $sentTo) !== '' ? trim((string) $sentTo) : trim(is_string($customerEmail) ? $customerEmail : '');
        if ($address === '') {
            throw self::refusal('no_address', 'Er is geen e-mailadres bekend. Open het document en vul het adres in.');
        }

        return $address;
    }

    /**
     * @param  Kind  $kind
     */
    private function mayResend(User $user, array $kind): bool
    {
        return $this->modules->isOn($kind['module']) && array_all($kind['rights'], static fn (string $right): bool => $user->hasRight($right));
    }

    /** The documents of a kind with an undelivered mail that still matters: not settled, cancelled, archived or deleted. */
    private function failed(string $key, User $user): Builder
    {
        $kind = self::KINDS[$key];
        $query = DB::table($kind['table'])->where('tenant_id', $this->tenancy->id())->whereNotNull($kind['error']);

        return match ($key) {
            // Without `offertes.alle` somebody only sees the quotes they own.
            'offerte' => $query->where('status', 'verzonden')->whereNull('deleted_at')->whereNull('archived_at')
                ->when(! QuoteAccess::seesAll($user), static fn (Builder $own): Builder => $own->where('owner_id', $user->id)),
            'factuur' => $query->where('status', 'definitief')->whereNull('credited_at')->whereNull('archived_at')->whereNull('handed_over_at'),
            'bestelling' => $query->where('status', '!=', 'geannuleerd')->whereNull('archived_at'),
            'inkooporder' => $query->whereIn('status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED]),
            default => $query->whereNotIn('status', [WorkOrder::DONE, WorkOrder::CANCELLED])->whereNull('deleted_at')->whereNull('archived_at'),
        };
    }
}
