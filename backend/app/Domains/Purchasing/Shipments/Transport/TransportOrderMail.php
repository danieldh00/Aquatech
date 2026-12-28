<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use App\Domains\Mail\KnowsWhenQueued;
use App\Domains\Purchasing\Shipments\ShipmentDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * A transport order to the carrier with the PDF attached (Melding: TAK-0088). Queued (ADR 0019); the PDF is drawn when
 * the mail is sent, so the queue never carries the file.
 */
final class TransportOrderMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use KnowsWhenQueued, Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $orderId, public readonly string $mailSubject, public readonly string $text, public readonly ?int $sentBefore = null, public readonly ?string $sentToBefore = null)
    {
        $this->queuedAt = now()->getTimestamp();
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        $paragraphs = '';
        foreach (preg_split("/\n{2,}/", $this->text) ?: [] as $paragraph) {
            $paragraphs .= '<p>'.nl2br(e($paragraph)).'</p>';
        }

        return new Content(htmlString: $paragraphs);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $order = TransportOrder::query()->findOrFail($this->orderId);
        $pdf = app(TransportOrderPdf::class);

        $attachments = [Attachment::fromData(fn (): string => $pdf->render($order), $pdf->fileName($order))->withMime('application/pdf')];
        foreach (ShipmentDocument::query()->select(['id', 'name', 'data'])->where('shipment_id', $order->shipment_id)->where('with_transport_order', true)->orderBy('created_at')->get() as $document) {
            $attachments[] = Attachment::fromData(static fn (): string => Crypt::decryptString($document->data), $document->name)->withMime('application/pdf');
        }

        return $attachments;
    }

    /** The queue gave up: the order goes back to the mail before this one, if any, and says why. */
    public function failed(?Throwable $error): void
    {
        $order = TransportOrder::query()->select(['id', 'mail_sent_at', 'mail_sent_to'])->find($this->orderId);
        if ($order !== null && ! $this->mailedAgainSince($order->mail_sent_at)) {
            TransportOrder::query()->whereKey($order->id)->update(['mail_sent_at' => self::moment($this->sentBefore ?? null), 'mail_sent_to' => $this->sentToBefore ?? $order->mail_sent_to, 'mail_error' => 'De mail naar '.Str::limit((string) $order->mail_sent_to, 200).' kon niet worden verstuurd. Controleer het adres en verstuur de opdracht opnieuw.']);
        }
    }
}
