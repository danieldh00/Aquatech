<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The reminder for an online order that was not paid after an hour: how long the stock is still held and a link to the
 * order page, where the payment can be finished. Encrypted in the queue: a guest link carries the access token of the order.
 */
final class OrderPaymentReminderMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $number,
        public readonly string $name,
        public readonly int $holdHours,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('webshop.mail_reminder_subject', ['number' => $this->number]));
    }

    public function content(): Content
    {
        $name = e($this->name);
        $text = e(__('webshop.mail_reminder_text', ['hours' => $this->holdHours]));
        $number = e($this->number);
        $link = '<p><a href="'.e($this->url).'">'.e(__('webshop.mail_order_button')).'</a></p>';

        return new Content(htmlString: <<<HTML
            <p>Hallo {$name},</p>
            <p>{$text}</p>
            <p><strong>Bestelling {$number}</strong></p>
            {$link}
            HTML);
    }
}
