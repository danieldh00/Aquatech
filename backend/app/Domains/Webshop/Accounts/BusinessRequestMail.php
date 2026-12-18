<?php

namespace App\Domains\Webshop\Accounts;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A request for a business account (registration with company details, or "Mijn account") to the company address. The
 * administrator approves it on the customer card. Reply-to is the customer. Encrypted on the queue: it carries contact details.
 */
final class BusinessRequestMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $companyName,
        public readonly string $customerName,
        public readonly string $customerEmail,
        public readonly ?string $kvkNumber,
        public readonly ?string $vatNumber,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('webshop.mail_business_request_subject', ['company' => str_replace(["\r", "\n"], ' ', $this->companyName)]),
            replyTo: [new Address($this->customerEmail, str_replace(["\r", "\n"], ' ', $this->customerName))],
        );
    }

    public function content(): Content
    {
        $rows = ['Bedrijfsnaam' => $this->companyName, 'Naam' => $this->customerName, 'E-mail' => $this->customerEmail, 'KvK-nummer' => $this->kvkNumber, 'Btw-nummer' => $this->vatNumber];
        $list = '';
        foreach ($rows as $label => $value) {
            if ($value !== null && $value !== '') {
                $list .= '<li>'.e($label).': '.e($value).'</li>';
            }
        }

        return new Content(htmlString: '<p>'.e(__('webshop.mail_business_request_text')).'</p><ul>'.$list.'</ul>');
    }
}
