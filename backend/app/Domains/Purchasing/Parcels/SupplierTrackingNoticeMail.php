<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * To our own people: the supplier entered tracking links for a purchase order (Melding: TAK-0650).
 */
final class SupplierTrackingNoticeMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $number, public readonly int $parcels, public readonly string $link)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Track & trace ingevuld bij inkooporder '.$this->number);
    }

    public function content(): Content
    {
        $what = $this->parcels === 1 ? '1 pakket' : $this->parcels.' pakketten';

        return new Content(htmlString: '<p>De leverancier heeft track &amp; trace ingevuld voor '.$what.' van inkooporder '.e($this->number).'.</p><p><a href="'.e($this->link).'">Inkooporder openen</a></p>');
    }
}
