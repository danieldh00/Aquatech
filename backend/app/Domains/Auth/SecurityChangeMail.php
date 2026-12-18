<?php

namespace App\Domains\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Notifies the owner after a change to their sign-in details (ASVS 2.2.3, 2.5.5).
 * Queued: only the queue container may reach Microsoft Graph.
 */
final class SecurityChangeMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** Moment of the change, fixed here: the worker may render the mail much later after retries. */
    public readonly string $changedAt;

    public function __construct(public readonly string $change)
    {
        $this->changedAt = now()->timezone('Europe/Amsterdam')->format('d-m-Y H:i');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'AquaTech Hub: '.$this->change);
    }

    public function content(): Content
    {
        $change = e($this->change);
        $time = e($this->changedAt);

        return new Content(htmlString: <<<HTML
            <p>Op je account van AquaTech Hub is zojuist het volgende gewijzigd: <strong>{$change}</strong> ({$time}).</p>
            <p>Was jij dit niet? Draai de noodrem (<code>auth:revoke-sessions</code>) en volg het incidentdraaiboek (docs/incidentdraaiboek.md).</p>
            HTML);
    }
}
