<?php

namespace App\Domains\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class TestMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'AquaTech Hub: testmail');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>De mailkoppeling van AquaTech Hub werkt.</p>');
    }
}
