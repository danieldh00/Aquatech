<?php

namespace App\Domains\Team;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Invitation for the mobile app (Melding: TAK-0036): the address of /pwa and how to put it on the home screen of an
 * iPhone or an Android phone. No link to sign in with: the user signs in with the own password, as in the app.
 */
final class AppInviteMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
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
        public readonly string $company,
        public readonly string $inviterName = '',
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'AquaTech: de app op je telefoon');
    }

    public function content(): Content
    {
        $name = e($this->recipientName);
        $url = e($this->url);
        $company = e($this->company);
        $who = $this->inviterName === '' ? $company : e($this->inviterName).' van '.$company;

        return new Content(htmlString: <<<HTML
            <p>Hallo {$name},</p>
            <p>{$who} nodigt je uit voor de AquaTech-app op je telefoon: inkooporders, gesprekken met leveranciers, picken, ontvangen en tellen.</p>
            <p>Open deze mail op je telefoon en tik op de link: <a href="{$url}">{$url}</a>. Log in met je eigen gebruikersnaam en wachtwoord.</p>
            <p><strong>iPhone:</strong> open de link in Safari, tik onderin op Delen (het vierkantje met het pijltje omhoog), kies <em>Zet op beginscherm</em> en tik op <em>Voeg toe</em>.</p>
            <p><strong>Android:</strong> open de link in Chrome, tik rechtsboven op het menu (⋮) en kies <em>App installeren</em> of <em>Toevoegen aan startscherm</em>.</p>
            <p>Daarna open je AquaTech met het icoon op je beginscherm, net als een gewone app. Verwachtte je deze mail niet? Dan hoef je niets te doen.</p>
            HTML);
    }
}
