<?php

namespace App\Domains\WorkOrders\Mail;

use App\Domains\Mail\ForSalesKind;
use App\Domains\Mail\KnowsWhenQueued;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/**
 * The appointment to the customer (ADR 0081): the text of the planner and a button to the appointment link. Queued
 * (ADR 0019); a reply goes to the company address. The queued job is encrypted, because the link carries the token.
 */
final class AppointmentMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use ForSalesKind, KnowsWhenQueued, Queueable;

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
        public readonly ?string $workOrderId = null,
        public readonly ?int $sentBefore = null,
        public readonly ?string $sentToBefore = null,
    ) {
        $this->queuedAt = now()->getTimestamp();
        $this->afterCommit();
    }

    /** The queue gave up: the work order goes back to the mail before this one, if any, and says so (Melding: TAK-0540). */
    public function failed(?Throwable $error): void
    {
        // Null on a job that was queued before these fields existed.
        $workOrder = ($this->workOrderId ?? null) === null ? null : WorkOrder::query()->select(['id', 'sent_at', 'sent_to'])->find($this->workOrderId);
        if ($workOrder !== null && ! $this->mailedAgainSince($workOrder->sent_at)) {
            WorkOrder::query()->whereKey($workOrder->id)->update([
                'sent_at' => self::moment($this->sentBefore ?? null), 'sent_to' => $this->sentToBefore ?? $workOrder->sent_to,
                'mail_error' => 'De mail met de afspraak kon niet worden verstuurd.',
            ]);
        }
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
