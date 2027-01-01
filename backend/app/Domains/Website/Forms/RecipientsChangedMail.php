<?php

namespace App\Domains\Website\Forms;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To who got the aanvragen of the website until now: somebody who takes them over does not do that unseen. */
final class RecipientsChangedMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** @param  list<string>  $recipients  Who gets them from now on */
    public function __construct(public readonly string $changedBy, public readonly array $recipients)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'De aanvragen van de website gaan naar een ander adres');
    }

    public function content(): Content
    {
        $by = e($this->changedBy);
        $recipients = e(implode(', ', $this->recipients));

        return new Content(htmlString: <<<HTML
            <p>{$by} heeft gewijzigd wie de aanvragen van aquatechservice.nl per mail krijgt. Dat is nu: {$recipients}.</p>
            <p>Klopt dit niet? Zet het dan meteen terug in de Hub, bij Website > Instellingen, en wijzig het wachtwoord van wie dit deed.</p>
            HTML);
    }
}
