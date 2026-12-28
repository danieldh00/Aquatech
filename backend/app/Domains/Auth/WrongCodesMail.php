<?php

namespace App\Domains\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner of an account that somebody entered the right password and then several wrong codes (Melding: TAK-0531): when
 * that was not the owner, the password is known to someone else. Queued: only the queue container may reach Microsoft Graph.
 */
final class WrongCodesMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** Moment of the last wrong code, fixed here: the worker may render the mail much later after retries. */
    public readonly string $at;

    public function __construct()
    {
        $this->at = now()->timezone('Europe/Amsterdam')->format('d-m-Y H:i');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'AquaTech Hub: meerdere foute inlogcodes op je account');
    }

    public function content(): Content
    {
        $times = LoginDelay::FREE_CODES;
        $at = e($this->at);

        return new Content(htmlString: <<<HTML
            <p>Bij het inloggen op je account van AquaTech Hub is het juiste wachtwoord ingevuld en daarna {$times} keer een foute code van tweestapsverificatie (laatst op {$at}). Er is niet ingelogd.</p>
            <p>Was jij dit zelf? Dan hoef je niets te doen; na meer foute codes moet je steeds langer wachten.</p>
            <p>Was jij dit niet? Dan kent iemand anders je wachtwoord. Wijzig het direct via Mijn profiel en meld het aan je beheerder.</p>
            HTML);
    }
}
