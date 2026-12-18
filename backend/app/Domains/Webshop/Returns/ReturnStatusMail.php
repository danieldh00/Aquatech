<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A mail about a return (ADR 0090), with the texts of the old shop (ReturnText): asked (to the customer, and a note to
 * the shop), approved (with the address to send it to), refused (with the reason) and completed (with the credit note).
 * Replies go to the company address. Encrypted in the queue: it carries the customer's name, address and note.
 */
final class ReturnStatusMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  string  $kind  status of the return, or `melding` = the note to the shop about a new request
     * @param  list<string>  $paragraphs
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $number,
        public readonly string $mailSubject,
        public readonly array $paragraphs,
        public readonly ?string $replyAddress = null,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->replyAddress !== null ? [new Address($this->replyAddress)] : []);
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html($this->paragraphs));
    }
}
