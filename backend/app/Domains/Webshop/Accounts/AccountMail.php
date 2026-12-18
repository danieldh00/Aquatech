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
 * A mail of a shop account with one link: confirm the e-mail address, choose a new password (ADR 0048), the customer
 * account an employee set up, or a change of the e-mail address from Mijn profiel (TAK-0172), with the texts of the old app (AccountMailText). Queued (ADR 0019) and encrypted in the
 * queue, because the job carries the one-time link.
 */
final class AccountMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const string VERIFY = AccountMailText::VERIFY;

    public const string RESET = AccountMailText::RESET;

    public const string INVITE = AccountMailText::INVITE;

    public const string EMAIL_CHANGE = AccountMailText::EMAIL_CHANGE;

    public const string EMAIL_CHANGE_NOTICE = AccountMailText::EMAIL_CHANGE_NOTICE;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  self::VERIFY|self::RESET|self::INVITE|self::EMAIL_CHANGE|self::EMAIL_CHANGE_NOTICE  $kind
     * @param  string  $company  name of the company, for the invitation
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $recipientName,
        public readonly string $url,
        public readonly string $company = '',
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->texts()['subject']);
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html($this->texts()['paragraphs']));
    }

    /**
     * @return array{subject: string, paragraphs: list<string>}
     */
    private function texts(): array
    {
        return AccountMailText::mail($this->kind, $this->recipientName, $this->company, $this->url);
    }
}
