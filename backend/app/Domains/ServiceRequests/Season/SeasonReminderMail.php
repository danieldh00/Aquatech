<?php

namespace App\Domains\ServiceRequests\Season;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A seizoensherinnering to a customer (ADR 0102), with a button to the contact page and a link to
 * unsubscribe when the webshop has a public address.
 * Queued; when the queue gives up, the claim is taken back, so the next hourly round tries again within the window.
 * Encrypted on the queue: the text carries customer data.
 */
final class SeasonReminderMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $claimId,
        public readonly string $mailSubject,
        public readonly string $text,
        public readonly ?string $buttonUrl,
        public readonly ?string $unsubscribeUrl,
        public readonly ?string $replyAddress,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->replyAddress !== null ? [$this->replyAddress] : []);
    }

    public function content(): Content
    {
        $html = '';
        foreach (preg_split("/\n{2,}/", $this->text) ?: [] as $paragraph) {
            $html .= '<p>'.nl2br(e($paragraph)).'</p>';
        }
        if ($this->buttonUrl !== null) {
            $html .= '<p><a href="'.e($this->buttonUrl).'">Afspraak aanvragen</a></p>';
        }
        if ($this->unsubscribeUrl !== null) {
            $html .= '<p><small>Wilt u deze herinneringen niet meer ontvangen? <a href="'.e($this->unsubscribeUrl).'">Meld u af</a>.</small></p>';
        }

        return new Content(htmlString: $html);
    }

    public function failed(?Throwable $error): void
    {
        // The claim id is the uuid of this job's own row, so no tenant_id filter is needed (a queued job has no tenancy).
        DB::table('season_reminders_sent')->where('id', $this->claimId)->where('skipped', false)->delete();
    }
}
