<?php

namespace App\Domains\Webshop\Contact;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A message from the contact page of the shop to the company address (ADR 0124). Reply-to is the visitor, so answering
 * the mail reaches them. Encrypted on the queue, because it carries what the visitor typed.
 */
final class ContactMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $senderName,
        public readonly string $senderEmail,
        public readonly ?string $phone,
        public readonly ?string $orderNumber,
        public readonly string $subjectKey,
        public readonly string $messageText,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Contactformulier webshop: '.ContactSubjects::labelOf($this->subjectKey),
            replyTo: [new Address($this->senderEmail, $this->senderName)],
        );
    }

    public function content(): Content
    {
        $details = [
            'Naam' => $this->senderName,
            'E-mail' => $this->senderEmail,
            'Telefoon' => $this->phone,
            'Bestelnummer' => $this->orderNumber,
            'Onderwerp' => ContactSubjects::labelOf($this->subjectKey),
        ];
        $rows = '';
        foreach ($details as $label => $value) {
            if ($value !== null && $value !== '') {
                $rows .= e($label).': '.e($value).'<br>';
            }
        }
        $message = nl2br(e($this->messageText), false);

        return new Content(htmlString: "<p>Nieuw bericht via het contactformulier van de webshop.</p><p>{$rows}</p><p>{$message}</p><p>Beantwoord deze mail om de afzender te antwoorden. Het bericht staat ook in de Hub, onder Aanvragen.</p>");
    }
}
