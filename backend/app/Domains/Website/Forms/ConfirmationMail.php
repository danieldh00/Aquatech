<?php

namespace App\Domains\Website\Forms;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Mail\MailSite;
use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Tells the visitor that the form arrived. It goes to an address that anyone can fill in, so it only has the text of the settings
 * and nothing from the form.
 */
final class ConfirmationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $mailSubject, public readonly string $text, public readonly ?string $answerTo)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->answerTo === null ? [] : [new Address($this->answerTo)]);
    }

    /** In the look of the website (Melding: TAK-0697). */
    public function headers(): Headers
    {
        return new Headers(text: [MailSite::HEADER => Inquiry::SERVICE]);
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html(preg_split('/\R{2,}/', trim($this->text)) ?: []));
    }
}
