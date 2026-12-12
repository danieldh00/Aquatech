<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Confirmation of a webshop order (ADR 0048): the lines with their prices incl. VAT, shipping, total and a link to the
 * order page. Encrypted in the queue: a guest link carries the access token of the order.
 */
final class OrderConfirmationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  list<array{name: string, qty: int, unit: string, incl_cents: int}>  $lines
     */
    public function __construct(
        public readonly string $number,
        public readonly string $name,
        public readonly bool $paid,
        public readonly array $lines,
        public readonly int $shippingInclCents,
        public readonly int $totalInclCents,
        public readonly ?string $url,
        public readonly ?string $vatShiftedNumber = null,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('webshop.mail_order_subject', ['number' => $this->number]));
    }

    public function content(): Content
    {
        $rows = '';
        foreach ($this->lines as $line) {
            $rows .= '<tr><td>'.e((string) $line['qty']).' '.e($line['unit']).'</td><td>'.e($line['name']).'</td><td style="text-align:right">'.e(self::euro($line['incl_cents'])).'</td></tr>';
        }
        $name = e($this->name);
        $intro = e(__($this->paid ? 'webshop.mail_order_paid' : 'webshop.mail_order_received'));
        $number = e($this->number);
        $shipping = e(self::euro($this->shippingInclCents));
        $total = e(self::euro($this->totalInclCents));
        // VAT shifted to the buyer (ADR 0092): the total carries no VAT and the mail says why.
        $totalLabel = e($this->vatShiftedNumber === null ? __('webshop.mail_order_total') : __('webshop.mail_order_total_shifted', ['vat' => $this->vatShiftedNumber]));
        $link = $this->url === null ? '' : '<p><a href="'.e($this->url).'">'.e(__('webshop.mail_order_button')).'</a></p>';

        return new Content(htmlString: <<<HTML
            <p>Hallo {$name},</p>
            <p>{$intro}</p>
            <p><strong>Bestelling {$number}</strong></p>
            <table cellpadding="4">{$rows}
            <tr><td></td><td>Verzendkosten</td><td style="text-align:right">{$shipping}</td></tr>
            <tr><td></td><td><strong>{$totalLabel}</strong></td><td style="text-align:right"><strong>{$total}</strong></td></tr>
            </table>
            {$link}
            HTML);
    }

    /** Cents as Dutch euros: € 1.234,56. */
    private static function euro(int $cents): string
    {
        return '€ '.number_format($cents / 100, 2, ',', '.');
    }
}
