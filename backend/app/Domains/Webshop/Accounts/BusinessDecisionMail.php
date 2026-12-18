<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;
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

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $customerName, public readonly bool $approved)
    {
        $this->afterCommit();
    }

    /**
     * The built-in subject and text of the mail (the language file); the organisation may have its own.
     *
     * @return array{subject: string, body: string}
     */
    public static function builtIn(bool $approved): array
    {
        $kind = $approved ? 'approved' : 'rejected';

        $subject = trans('webshop.mail_business_'.$kind.'_subject');
        $body = trans('webshop.mail_business_'.$kind.'_text');

        return ['subject' => is_string($subject) ? $subject : '', 'body' => is_string($body) ? $body : ''];
    }

    /**
     * The text to send: the own one of the organisation, else the built-in one.
     *
     * @return array{subject: string, body: string}
     */
    private function ownText(): array
    {
        return MailTexts::resolve($this->approved ? 'business_approved' : 'business_rejected', self::builtIn($this->approved));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: MailTemplate::subject($this->ownText()['subject'], ['name' => $this->customerName]));
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html(MailTemplate::paragraphs($this->ownText()['body'], ['name' => $this->customerName])));
    }
}
