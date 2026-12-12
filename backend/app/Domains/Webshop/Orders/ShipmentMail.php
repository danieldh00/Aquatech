<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The shipping mail of one shipment (ADR 0059): what is in it, the track & trace link when the carrier gave one, and
 * whether more follows. For pickup it says the order is ready.
 */
final class ShipmentMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  list<array{name: string, qty: int, unit: string}>  $lines
     */
    public function __construct(
        public readonly string $number,
        public readonly string $name,
        public readonly bool $pickup,
        public readonly bool $complete,
        public readonly array $lines,
        public readonly ?string $trackingCode,
        public readonly ?string $trackingUrl,
    ) {}

    public function envelope(): Envelope
    {
        $subject = match (true) {
            $this->pickup => "Bestelling {$this->number} ligt klaar om af te halen",
            $this->trackingCode !== null => "Bestelling {$this->number} is onderweg (volgcode {$this->trackingCode})",
            default => "Bestelling {$this->number} is onderweg",
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $rows = '';
        foreach ($this->lines as $line) {
            $rows .= '<tr><td>'.e((string) $line['qty']).' '.e($line['unit']).'</td><td>'.e($line['name']).'</td></tr>';
        }
        $name = e($this->name);
        $number = e($this->number);
        $intro = match (true) {
            $this->pickup && $this->complete => 'Je bestelling ligt klaar om af te halen.',
            $this->pickup => 'Een deel van je bestelling ligt klaar om af te halen. De rest volgt zodra het binnen is.',
            $this->complete => 'Je bestelling is onderweg.',
            default => 'Een deel van je bestelling is onderweg. De rest volgt zodra het binnen is.',
        };
        $tracking = '';
        if ($this->trackingCode !== null && $this->trackingUrl !== null) {
            $tracking = '<p>Volg je pakket met volgcode <strong>'.e($this->trackingCode).'</strong>: <a href="'.e($this->trackingUrl).'">pakket volgen</a></p>';
        }

        return new Content(htmlString: <<<HTML
            <p>Hallo {$name},</p>
            <p>{$intro}</p>
            <p><strong>Bestelling {$number}</strong></p>
            <table cellpadding="4">{$rows}</table>
            {$tracking}
            HTML);
    }
}
