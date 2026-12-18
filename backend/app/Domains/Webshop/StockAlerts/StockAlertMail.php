<?php

namespace App\Domains\Webshop\StockAlerts;

use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one mail of a stock alert: the article can be ordered again, with a link to the shop when it has a web address,
 * in the words of the old shop (StockAlertText).
 * Encrypted on the queue: the text carries customer data.
 */
final class StockAlertMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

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
        return new Envelope(subject: StockAlertText::mail($this->name, $this->code, $this->url)['subject']);
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html(StockAlertText::mail($this->name, $this->code, $this->url)['paragraphs']));
    }
}
