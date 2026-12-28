<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\PaymentOptions;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One reminder mail for an online order that is still unpaid an hour after it was placed (Beheer > Koppelingen > Betalen (Mollie), on by
 * default), from the scheduler. An order gets it once (`payment_reminder_sent_at`, claimed with a conditional update), only
 * while its stock is still held, and only when mail is set up and the shop has a web address for the link. A sales order that
 * is paid up front gets the same one reminder after a week, with the bank details (Melding: TAK-0540).
 */
final class OrderPaymentReminders
{
    /** Minutes an online order stays unpaid before the reminder. */
    public const int AFTER_MINUTES = 60;

    /** Days a prepaid sales order waits for its bank payment before the reminder. */
    public const int PREPAID_AFTER_DAYS = 7;

    /** An older order is something to call about, not to mail about (also what stood open when this reminder was new). */
    private const int PREPAID_UNTIL_DAYS = 30;

    private const int BATCH = 100;

    public function __construct(
        private readonly PaymentOptions $options,
        private readonly OrderConfirmations $confirmations,
        private readonly MailAccount $mail,
        private readonly CompanyProfile $company,
        private readonly PrepaymentInstructions $prepayment,
    ) {}

    /**
     * @return int the number of reminders queued
     */
    public function send(): int
    {
        if (! $this->options->reminderOn() || $this->mail->source() === 'none') {
            return 0;
        }
        $holdHours = $this->options->holdHours();
        $orders = $this->unpaid()->where('source', WebOrder::SOURCE_SHOP)
            ->where('created_at', '<', now()->subMinutes(self::AFTER_MINUTES))
            // Not when the hold is shorter than the wait or the order is about to lapse: the reminder would arrive too late to act on.
            ->where('created_at', '>', now()->subHours($holdHours)->addMinutes(self::AFTER_MINUTES))
            ->orderBy('created_at')->limit(self::BATCH)->get();
        // Sales orders that are paid up front wait for a bank payment, which takes days (Melding: TAK-0540).
        $prepaid = $this->unpaid()->where('source', '!=', WebOrder::SOURCE_SHOP)
            ->whereBetween('created_at', [now()->subDays(self::PREPAID_UNTIL_DAYS), now()->subDays(self::PREPAID_AFTER_DAYS)])
            ->orderBy('created_at')->limit(self::BATCH)->get();

        $sent = 0;
        foreach ([...$orders, ...$prepaid] as $order) {
            try {
                if ($order->isPrepaidSale() ? $this->remindPrepaid($order) : $this->remind($order, $holdHours)) {
                    $sent++;
                }
            } catch (Throwable $exception) {
                Log::warning('Webshop payment reminder not queued', ['order' => $order->number, 'error' => $exception::class]);
            }
        }

        return $sent;
    }

    private function remind(WebOrder $order, int $holdHours): bool
    {
        $url = $this->confirmations->pageLink($order);
        if ($url === null) {
            return false;
        }
        if (! $this->claim($order)) {
            return false;
        }
        $text = OrderPaymentReminderText::mail([
            'number' => $order->number,
            'name' => $order->name,
            'total_incl_cents' => $order->total_incl_cents,
            'failed' => $order->pay_status === WebOrder::PAY_FAILED,
            // An online order can be paid until the hold time after placing (old `reservedUntilOf`).
            'reserved_until' => ($order->reserved_until ?? ($holdHours > 0 ? $order->created_at?->addHours($holdHours) : null))?->toIso8601String(),
            'released' => $order->reservation_released_at !== null,
            'link' => $url,
        ]);
        $this->queue($order, $text, $url);

        return true;
    }

    /** The reminder of a sales order that is paid up front: how to pay, with the same bank details as its confirmation. */
    private function remindPrepaid(WebOrder $order): bool
    {
        $how = $this->prepayment->of($order);
        $page = $how['online'] ? $this->confirmations->pageLink($order) : null;
        // Nothing to pay (the deposit covers it), no way to pay yet, or no address: the order stays open for the office.
        if ($how['amount_cents'] <= 0 || ($how['transfer'] === '' && $page === null) || filter_var($order->email, FILTER_VALIDATE_EMAIL) === false || ! $this->claim($order)) {
            return false;
        }
        $this->queue($order, OrderPaymentReminderText::prepaid($order->number, $order->name, $how['amount_cents'], OrderConfirmationText::howToPay(['amount_cents' => $how['amount_cents'], 'transfer' => $how['transfer'], 'page' => $page])), $page ?? '');

        return true;
    }

    /**
     * New orders that wait for their payment and had no reminder yet.
     *
     * @return EloquentBuilder<WebOrder>
     */
    private function unpaid(): EloquentBuilder
    {
        return WebOrder::query()
            ->select([...WebOrder::COLUMNS, 'tenant_id', 'guest_token_sealed'])
            ->where('status', WebOrder::NEW)
            ->where('payment_method', WebOrder::ONLINE)
            ->where(fn ($query) => $query->whereNull('pay_status')->orWhereIn('pay_status', [WebOrder::PAY_OPEN, WebOrder::PAY_FAILED]))
            ->whereNull('payment_reminder_sent_at');
    }

    /** Takes the one reminder of this order; false when another round or a payment was first. */
    private function claim(WebOrder $order): bool
    {
        return DB::table('web_orders')
            ->where('id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            // Same conditions as the selection: a payment or expiry between select and claim must win.
            ->where('status', WebOrder::NEW)
            ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhereIn('pay_status', [WebOrder::PAY_OPEN, WebOrder::PAY_FAILED]))
            ->whereNull('payment_reminder_sent_at')
            ->update(['payment_reminder_sent_at' => now()]) === 1;
    }

    /**
     * @param  array{subject: string, paragraphs: list<string>}  $text
     */
    private function queue(WebOrder $order, array $text, string $url): void
    {
        $companyAddress = $this->company->get()['email'];
        $replyTo = filter_var($companyAddress, FILTER_VALIDATE_EMAIL) !== false ? $companyAddress : null;
        Mail::to($order->email)->queue(new OrderPaymentReminderMail($order->number, $text['subject'], $text['paragraphs'], $url, $replyTo));
    }
}
