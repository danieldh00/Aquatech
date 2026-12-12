<?php

namespace App\Domains\Webshop\Returns;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A mail about a return (ADR 0090), with the texts of the old shop: asked (to the customer, and a note to the shop),
 * approved (with the address to send it to), refused (with the reason) and completed.
 */
final class ReturnStatusMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  string  $kind  status of the return, or `melding` = the note to the shop about a new request
     * @param  list<array{name: string, qty: int, unit: string}>  $lines
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $number,
        public readonly string $orderNumber,
        public readonly string $name,
        public readonly string $email,
        public readonly array $lines,
        public readonly string $note,
        public readonly string $returnAddress,
        public readonly int $refundCents,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->kind) {
            'aangevraagd' => "Retouraanvraag {$this->number} ontvangen",
            'goedgekeurd' => "Retour {$this->number} goedgekeurd",
            'afgewezen' => "Retour {$this->number} afgewezen",
            'afgerond' => "Retour {$this->number} afgehandeld",
            default => "Nieuwe retouraanvraag {$this->number}",
        });
    }

    public function content(): Content
    {
        $rows = '';
        foreach ($this->lines as $line) {
            $rows .= '<tr><td>'.e((string) $line['qty']).' '.e($line['unit']).'</td><td>'.e($line['name']).'</td></tr>';
        }
        $number = e($this->number);
        $order = e($this->orderNumber);
        $note = $this->note === '' ? '' : '<p>'.nl2br(e($this->note)).'</p>';
        $body = match ($this->kind) {
            'aangevraagd' => '<p>We hebben je retouraanvraag ontvangen. We beoordelen hem zo snel mogelijk en laten je weten wat je kunt doen.</p>',
            'goedgekeurd' => '<p>Je retour is goedgekeurd.</p>'.($this->returnAddress !== ''
                ? '<p>Stuur de artikelen terug naar:<br>'.nl2br(e($this->returnAddress)).'</p><p>Vermeld retournummer <strong>'.$number.'</strong> in het pakket.</p>'
                : '<p>Het retouradres ontvang je van ons; antwoord op deze mail als je het nog niet hebt. Vermeld retournummer <strong>'.$number.'</strong> in het pakket.</p>').$note,
            'afgewezen' => '<p>We kunnen je retour helaas niet accepteren.</p>'.$note,
            'afgerond' => '<p>We hebben de artikelen van je retour ontvangen en de retour afgehandeld.</p>'
                .($this->refundCents > 0 ? '<p>We betalen '.e(number_format($this->refundCents / 100, 2, ',', '.')).' euro terug via de betaalwijze waarmee je betaalde.</p>' : ''),
            default => '<p>Nieuwe retouraanvraag van '.e($this->name).' ('.e($this->email).').</p>'.$note,
        };
        $greeting = $this->kind === 'melding' ? '' : '<p>Hallo '.e($this->name).',</p>';

        return new Content(htmlString: <<<HTML
            {$greeting}
            {$body}
            <p><strong>Retour {$number}</strong> bij bestelling {$order}</p>
            <table cellpadding="4">{$rows}</table>
            HTML);
    }
}
