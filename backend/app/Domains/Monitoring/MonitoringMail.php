<?php

namespace App\Domains\Monitoring;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A notice of the monitoring by e-mail (ADR 0116). Deliberately not queued: the alarm must also arrive when the queue
 * itself is the problem, so the round in the scheduler sends it directly and records a failure in `notify_error`.
 */
final class MonitoringMail extends Mailable
{
    public function __construct(public readonly string $mailSubject, public readonly string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        $paragraphs = '';
        foreach (preg_split("/\n{2,}/", $this->body) ?: [] as $paragraph) {
            $paragraphs .= '<p>'.nl2br(e($paragraph)).'</p>';
        }

        return new Content(htmlString: $paragraphs);
    }
}
