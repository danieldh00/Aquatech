<?php

namespace App\Domains\Webshop\StockAlerts;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one mail of a stock alert: the article can be ordered again, with a link to the shop when it has a web address.
 */
final class StockAlertMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly ?string $url,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('webshop.mail_stock_alert_subject', ['name' => $this->name]));
    }

    public function content(): Content
    {
        $text = e(__('webshop.mail_stock_alert_text', ['name' => $this->name, 'code' => $this->code]));
        $link = $this->url === null ? '' : '<p><a href="'.e($this->url).'">'.e(__('webshop.mail_stock_alert_button')).'</a></p>';

        return new Content(htmlString: "<p>{$text}</p>{$link}");
    }
}
