<?php

namespace App\Domains\WorkOrders\Mail;

use App\Domains\Mail\ForSalesKind;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The appointment to the customer (ADR 0081): the text of the planner and a button to the appointment link. Queued
 * (ADR 0019); a reply goes to the company address. The queued job is encrypted, because the link carries the token.
 */
final class AppointmentMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use ForSalesKind, Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $mailSubject,
        public readonly string $text,
        public readonly string $buttonLabel,
        public readonly string $url,
        public readonly string $replyToAddress,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->replyToAddress === '' ? [] : [new Address($this->replyToAddress)]);
    }

    public function content(): Content
    {
        $paragraphs = array_map(static fn (string $part): string => '<p>'.nl2br(e(trim($part))).'</p>', preg_split('/\n{2,}/', trim($this->text)) ?: []);
        $button = '<p><a href="'.e($this->url).'" style="display:inline-block;padding:10px 18px;background:#19924f;color:#ffffff;text-decoration:none;border-radius:6px">'.e($this->buttonLabel).'</a></p>';

        return new Content(htmlString: implode('', $paragraphs).$button);
    }
}
