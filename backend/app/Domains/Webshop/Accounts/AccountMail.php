<?php

namespace App\Domains\Webshop\Accounts;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A mail of a shop account with one link: confirm the e-mail address or choose a new password (ADR 0048).
 * Queued (ADR 0019) and encrypted in the queue, because the job carries the one-time link.
 */
final class AccountMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const string VERIFY = 'verify';

    public const string RESET = 'reset';

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $kind,
        public readonly string $recipientName,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('webshop.mail_'.$this->kind.'_subject'));
    }

    public function content(): Content
    {
        $name = e($this->recipientName);
        $url = e($this->url);
        $intro = e(__('webshop.mail_'.$this->kind.'_intro'));
        $button = e(__('webshop.mail_'.$this->kind.'_button'));
        $outro = e(__('webshop.mail_'.$this->kind.'_outro'));

        return new Content(htmlString: <<<HTML
            <p>Hallo {$name},</p>
            <p>{$intro}</p>
            <p><a href="{$url}">{$button}</a></p>
            <p>{$outro}</p>
            HTML);
    }
}
