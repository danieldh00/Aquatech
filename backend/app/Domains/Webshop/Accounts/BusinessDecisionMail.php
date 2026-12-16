<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The answer to a business account request, to the customer: approved (prices excl. VAT from now on) or rejected.
 * Queued and encrypted on the queue, because it carries the customer's name.
 */
final class BusinessDecisionMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $customerName, public readonly bool $approved)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->approved ? 'webshop.mail_business_approved_subject' : 'webshop.mail_business_rejected_subject'));
    }

    public function content(): Content
    {
        $values = ['name' => $this->customerName];
        $template = __($this->approved ? 'webshop.mail_business_approved_text' : 'webshop.mail_business_rejected_text');

        return new Content(htmlString: MailTemplate::html(MailTemplate::paragraphs(is_string($template) ? $template : '', $values)));
    }
}
