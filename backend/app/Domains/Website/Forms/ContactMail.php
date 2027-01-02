<?php

namespace App\Domains\Website\Forms;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPhoto;
use App\Domains\Mail\GraphTransport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A form of the website to the company. Reply-to is the visitor, so answering the mail reaches them; such an answer quotes this
 * mail, so it says nothing about the Hub. The queue only has the id: what the visitor typed and the photo are read when it is sent.
 */
final class ContactMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    private ?Inquiry $inquiry = null;

    public function __construct(public readonly string $inquiryId, public readonly string $mailSubject)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $inquiry = $this->inquiry();

        return new Envelope(subject: "{$this->mailSubject}: {$inquiry->name}", replyTo: [new Address($inquiry->email, $inquiry->name)]);
    }

    public function content(): Content
    {
        $inquiry = $this->inquiry();
        $rows = '';
        $details = [
            'Naam' => $inquiry->name,
            'E-mailadres' => $inquiry->email,
            'Telefoon' => $inquiry->phone,
            'Adres' => $inquiry->address,
            'Foto' => match (true) {
                $inquiry->photo === null => '',
                $this->fits($inquiry->photo) => 'Zie de bijlage',
                default => 'Ontvangen, maar te groot om mee te sturen',
            },
        ];
        foreach (array_filter($details, static fn (string $value): bool => $value !== '') as $label => $value) {
            $rows .= e($label).': '.e($value).'<br>';
        }

        return new Content(htmlString: "<p>{$rows}</p><p>".nl2br(e($inquiry->message), false).'</p>');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $photo = $this->inquiry()->photo;

        return $photo !== null && $this->fits($photo)
            ? [Attachment::fromData(static fn (): string => $photo->bytes(), 'foto.'.(InquiryPhoto::TYPES[$photo->mime] ?? 'jpg'))->withMime($photo->mime)]
            : [];
    }

    /** Read once per sending. An aanvraag that was deleted meanwhile has nothing to mail any more: the job then ends as failed. */
    private function inquiry(): Inquiry
    {
        return $this->inquiry ??= Inquiry::query()->findOrFail($this->inquiryId);
    }

    private function fits(InquiryPhoto $photo): bool
    {
        return $photo->size_bytes <= GraphTransport::MAX_ATTACHMENT_BYTES;
    }
}
