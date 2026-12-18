<?php

namespace App\Domains\News;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A news message by e-mail to one colleague (one mail per recipient, so nobody sees another address).
 * Queued (ADR 0019); a reply goes to the author.
 */
final class NewsMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $authorName,
        public readonly string $authorEmail,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: NewsText::get('mail_subject', ['title' => $this->title]),
            replyTo: [new Address($this->authorEmail, $this->authorName)],
        );
    }

    public function content(): Content
    {
        $title = e($this->title);
        $author = e($this->authorName);
        $footer = e(NewsText::get('mail_footer'));
        $paragraphs = '';
        foreach (preg_split("/\n{2,}/", $this->body) ?: [] as $paragraph) {
            $paragraphs .= '<p>'.nl2br(e($paragraph)).'</p>';
        }

        return new Content(htmlString: <<<HTML
            <h2>{$title}</h2>
            {$paragraphs}
            <p>— {$author}</p>
            <p>{$footer}</p>
            HTML);
    }
}
