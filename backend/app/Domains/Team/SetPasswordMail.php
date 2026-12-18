<?php

namespace App\Domains\Team;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Wachtwoord instellen": the invitation for a new user, also used to send a new link (ADR 0020).
 * Queued (ADR 0019) and encrypted in the queue, because the job carries the one-time link.
 */
final class SetPasswordMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $recipientName,
        public readonly string $url,
        public readonly int $validDays,
        public readonly string $company = 'AquaTech Service',
        public readonly string $inviterName = '',
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'AquaTech Hub: stel je wachtwoord in');
    }

    public function content(): Content
    {
        $name = e($this->recipientName);
        $url = e($this->url);
        $company = e($this->company);
        $days = $this->validDays === 1 ? '1 dag' : $this->validDays.' dagen';
        $who = $this->inviterName === '' ? $company : e($this->inviterName).' van '.$company;

        return new Content(htmlString: <<<HTML
            <p>Hallo {$name},</p>
            <p>{$who} heeft een account voor je aangemaakt in AquaTech Hub, het bedrijfsplatform van {$company} voor offertes, werkorders, planning, voorraad en de webshop.</p>
            <p>Kies zelf je wachtwoord via de knop of de link hieronder. Daarna kun je direct inloggen.</p>
            <p><a href="{$url}">Wachtwoord instellen</a></p>
            <p>Werkt de knop niet? Kopieer dan dit adres in je browser:<br>{$url}</p>
            <p>De link is {$days} geldig en werkt één keer. Is hij verlopen? Vraag dan een nieuwe aan bij {$company}. Verwachtte je deze mail niet? Dan hoef je niets te doen.</p>
            HTML);
    }
}
