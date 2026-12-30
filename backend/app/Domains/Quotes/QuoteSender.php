<?php

namespace App\Domains\Quotes;

use App\Domains\Account\ProfileData;
use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Mail\MailAccount;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Stock\PhaseOutLimit;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Mails a quote to the customer (ADR 0070): the subject and text come from the quote settings with the placeholders
 * filled in ({klant}, {nummer}, {titel}, {link}, {geldig_tot}, {bedrijf}). Sending makes the public link when there is
 * none yet, so the customer can accept online; the PDF is attached.
 *
 * @phpstan-import-type Part from InstallationInput
 */
final class QuoteSender
{
    /** Shown in the draft while the quote has no link yet; send() swaps it for the real link. */
    public const LINK_PLACEHOLDER = '(de link wordt bij het versturen gemaakt)';

    public function __construct(
        private readonly QuoteSettings $settings,
        private readonly InvoiceSettings $invoiceSettings,
        private readonly QuoteFlow $flow,
        private readonly QuoteLink $link,
        private readonly AuditLog $audit,
        private readonly MailAccount $mail,
        private readonly PhaseOutLimit $phaseOut,
    ) {}

    /**
     * The mail as the screen shows it before sending. Without a link yet, {link} shows where it will come.
     *
     * @return array{to: string|null, subject: string, text: string}
     */
    public function draft(Quote $quote, ?string $link = null): array
    {
        $settings = QuoteSettings::texts($this->settings->get(), $quote->kind);
        $company = $this->invoiceSettings->profile($quote->kind)['company_name'];
        $values = [
            'klant' => (string) ($quote->customer['contact'] ?? $quote->customer['name'] ?? $quote->customer_name),
            'nummer' => $quote->number,
            'titel' => $quote->title !== '' ? ' – '.$quote->title : '',
            'link' => $link ?? $this->link->url($quote) ?? self::LINK_PLACEHOLDER,
            'geldig_tot' => $quote->valid_until->format('d-m-Y'),
            'bedrijf' => $company,
        ];
        $to = $quote->customer['email'] ?? null;

        return [
            'to' => is_string($to) && $to !== '' ? $to : null,
            'subject' => QuoteSettings::fill($settings['mail_subject'], $values),
            'text' => trim((string) preg_replace("/\n{3,}/", "\n\n", QuoteSettings::fill($settings['mail_text'], $values))),
        ];
    }

    /**
     * The material inside a post of an Installatie quote.
     *
     * @return list<Part>
     */
    private static function partsOf(QuoteLine $line): array
    {
        $post = $line->installation['post'] ?? null;

        return is_array($post) ? InstallationInput::parts($post['parts'] ?? null) : [];
    }

    /**
     * Makes the link (or keeps it), queues the mail and remembers to whom and when.
     *
     * @throws QuoteRefused
     */
    public function send(Quote $quote, string $to, ?string $subject, ?string $text, User $actor): Quote
    {
        if ($quote->isLocked() || $quote->status === Quote::REJECTED) {
            throw QuoteRefused::text('status_refused', ['status' => Quote::STATUSES[$quote->status] ?? $quote->status]);
        }
        if ($quote->lines->isEmpty()) {
            throw QuoteRefused::text('no_lines', status: 422);
        }
        // Never offered to the customer when it can no longer be delivered: a quote from a plan or a copy, or stock that was sold since
        // (Melding: TAK-0589).
        $short = array_first($this->phaseOut->shortOnLines(array_values($quote->lines->filter(static fn (QuoteLine $line): bool => $line->counts())
            ->flatMap(static fn (QuoteLine $line): array => [
                ['article_id' => $line->article_id, 'code' => $line->code, 'quantity_hundredths' => $line->quantity_hundredths],
                ...array_map(static fn (array $part): array => ['article_id' => $part['article_id'], 'code' => $part['code'], 'quantity_hundredths' => $part['quantity_hundredths']], self::partsOf($line)),
            ])->all())));
        if ($short !== null) {
            throw new QuoteRefused(PhaseOutLimit::message($short), 409, 'phase_out_short');
        }
        if (! $this->mail->credentials()->complete()) {
            // Queued mail would never leave: refuse before the quote is shared or marked sent (TAK-0114).
            throw QuoteRefused::text('mail_not_configured');
        }
        if ($this->link->base() === '') {
            throw QuoteRefused::text('no_public_url');
        }
        $shared = $this->flow->share($quote);
        $link = $this->link->url($shared);
        if ($link === null) {
            throw QuoteRefused::text('no_public_url');
        }
        $draft = $this->draft($shared, $link);
        // The screen sends the draft back unchanged: the placeholder must become the real link.
        $body = str_replace(self::LINK_PLACEHOLDER, $link, $text ?? $draft['text']);
        if (! str_contains($body, $link)) {
            // An own text without the link still gives the customer the way to accept online.
            $body .= "\n\n".$link;
        }
        $pending = Mail::to($to);
        if (ProfileData::wantsCopy($actor) && $actor->email !== '') {
            $pending->bcc($actor->email);
        }
        $pending->queue((new QuoteMail($shared->id, $subject ?? $draft['subject'], $body))->forKind($shared->kind));
        $this->flow->markSent($shared, $to);
        $this->audit->record('offerte_verstuurd', $actor->id, ['quote' => $shared->id, 'number' => $shared->number]);

        return $shared;
    }
}
