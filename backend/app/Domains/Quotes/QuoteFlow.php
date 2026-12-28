<?php

namespace App\Domains\Quotes;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The steps of a quote after the draft (ADR 0070): status by staff, the public link, the answer of the customer,
 * archiving and deleting. An acceptance is evidence: name, moment, signature, chosen options, the totals and a hash of
 * the accepted content; after it the quote is locked.
 */
final class QuoteFlow
{
    /** Status changes staff may make: from => allowed targets. */
    private const array MOVES = [
        Quote::DRAFT => [Quote::SENT, Quote::ACCEPTED, Quote::REJECTED],
        Quote::SENT => [Quote::DRAFT, Quote::ACCEPTED, Quote::REJECTED],
        Quote::REJECTED => [Quote::DRAFT],
        Quote::ACCEPTED => [],
    ];

    public function __construct(private readonly QuoteBook $book, private readonly AuditLog $audit, private readonly QuoteSettings $settings, private readonly QuoteDecisionNotifier $notifier) {}

    /**
     * Staff sets the status. Accepted by staff records an acceptance of its own (via `medewerker`) and locks the quote.
     *
     * @throws QuoteRefused
     */
    public function setStatus(Quote $quote, string $status, ?string $reason, User $actor): Quote
    {
        $accepted = false;
        $done = DB::transaction(function () use ($quote, $status, $reason, $actor, &$accepted): Quote {
            $locked = $this->book->lock($quote->id);
            if ($locked->status === $status) {
                return $this->book->fresh($locked->id);
            }
            if (! in_array($status, self::MOVES[$locked->status] ?? [], true) || ($locked->acceptance !== null && $status !== Quote::DRAFT)) {
                throw QuoteRefused::text('status_refused', ['status' => Quote::STATUSES[$locked->status] ?? $locked->status], reason: 'status_refused');
            }
            if ($status === Quote::SENT || $status === Quote::ACCEPTED) {
                InstalmentPlans::assertDated($locked->id);
            }
            $now = CarbonImmutable::now();
            $fields = ['status' => $status];
            if ($status === Quote::ACCEPTED || $status === Quote::REJECTED) {
                $full = $this->book->fresh($locked->id);
                $fields['acceptance'] = $this->evidence($full, $status, (string) $actor->name, 'medewerker', [
                    'user_id' => $actor->id, 'reason' => $status === Quote::REJECTED ? $reason : null,
                ]);
                $fields['responded_at'] = $now;
                $accepted = $status === Quote::ACCEPTED;
            } elseif ($status === Quote::DRAFT) {
                // Back to concept: a refusal by staff is undone; a customer's answer stays as evidence only when accepted.
                $fields['acceptance'] = null;
                $fields['responded_at'] = null;
            }
            $locked->forceFill($fields)->save();
            $this->audit->record('offerte_status', $actor->id, ['quote' => $locked->id, 'number' => $locked->number, 'status' => $status]);

            return $this->book->fresh($locked->id);
        });
        if ($accepted) {
            QuoteAccepted::dispatch($done->id, $actor->id);
        }

        return $done;
    }

    /**
     * Makes the public link, or keeps the existing one (the customer may have it already). A concept becomes sent.
     *
     * @throws QuoteRefused
     */
    public function share(Quote $quote): Quote
    {
        return DB::transaction(function () use ($quote): Quote {
            $locked = $this->book->lock($quote->id);
            InstalmentPlans::assertDated($locked->id);
            // A link that no longer opens gets a new token, so a quote sent again always carries a working link.
            if ($locked->share_hash === null || $locked->share_token_sealed === null || QuoteLink::expired($locked->shared_at, $locked->valid_until)) {
                $token = QuoteLink::newToken();
                $locked->forceFill([
                    'share_hash' => QuoteLink::hash($token), 'share_token_sealed' => QuoteLink::seal($token), 'shared_at' => CarbonImmutable::now(),
                    'viewed_at' => null, 'last_viewed_at' => null, 'view_count' => 0,
                ]);
            }
            if ($locked->status === Quote::DRAFT) {
                $locked->status = Quote::SENT;
            }
            $locked->save();

            return $this->book->fresh($locked->id);
        });
    }

    /** Withdraws the public link; the old link no longer works. */
    public function unshare(Quote $quote): Quote
    {
        Quote::query()->whereKey($quote->id)->update(['share_hash' => null, 'share_token_sealed' => null, 'shared_at' => null]);

        return $this->book->fresh($quote->id);
    }

    /** Counts a visit of the public link. */
    public function viewed(Quote $quote): void
    {
        $now = CarbonImmutable::now();
        Quote::query()->whereKey($quote->id)->update([
            'viewed_at' => $quote->viewed_at ?? $now, 'last_viewed_at' => $now, 'view_count' => DB::raw('view_count + 1'),
        ]);
    }

    /**
     * The answer of the customer through the public link. Accepting needs a name, the terms and a signature, and the
     * version the customer saw: when the quote changed in between, the answer is refused (`changed`).
     *
     * @param  array{answer: string, name: string|null, terms: bool, signature: string|null, options: list<string>, reason: string|null, version: string|null}  $input
     * @param  array{ip: string, user_agent: string, via?: string, user_id?: string|null, extra?: array<string, mixed>}  $who  `via` is `link` (public link, default), `portaal` or `webshop` (signed in, no signature); `extra` is kept in the evidence (the order address and note of the shop acceptance)
     *
     * @throws QuoteRefused
     */
    public function respond(Quote $quote, array $input, array $who): Quote
    {
        $answer = $input['answer'] === Quote::ACCEPTED ? Quote::ACCEPTED : Quote::REJECTED;
        $name = trim(mb_substr((string) $input['name'], 0, 120));
        if ($answer === Quote::ACCEPTED) {
            if (mb_strlen($name) < 2) {
                throw QuoteRefused::text('name_required', status: 422, field: 'name');
            }
            if (! $input['terms']) {
                throw QuoteRefused::text('terms_required', status: 422, field: 'terms');
            }
            // A signed-in shop customer accepts with one confirmation; the evidence still holds the account, address and moment.
            if (($who['via'] ?? 'link') !== 'webshop' && ! self::validSignature($input['signature'])) {
                throw QuoteRefused::text('signature_required', status: 422, field: 'signature');
            }
        }
        $done = DB::transaction(function () use ($quote, $answer, $name, $input, $who): Quote {
            $locked = $this->book->lock($quote->id);
            if ($locked->acceptance !== null || $locked->status === Quote::ACCEPTED || $locked->status === Quote::REJECTED) {
                throw QuoteRefused::text('answered');
            }
            if ($locked->status !== Quote::SENT) {
                throw QuoteRefused::text('not_open');
            }
            if ($answer === Quote::ACCEPTED && $locked->isExpired()) {
                throw QuoteRefused::text('expired');
            }
            if ($answer === Quote::ACCEPTED) {
                // The version that is checked below must be the one the evidence names.
                QuoteTermsFiles::lock($locked->kind);
            }
            $full = $this->book->fresh($locked->id);
            if ($answer === Quote::ACCEPTED && $input['version'] !== QuoteBook::version($full)) {
                throw QuoteRefused::text('changed');
            }
            if ($answer === Quote::ACCEPTED) {
                // The customer's choice of options becomes part of the quote.
                $chosen = array_flip($input['options']);
                foreach ($full->lines as $line) {
                    if ($line->optional) {
                        QuoteLine::query()->whereKey($line->id)->update(['selected' => isset($chosen[$line->line_key])]);
                    }
                }
                $this->book->retotal($locked);
                $this->book->recount($locked);
                $full = $this->book->fresh($locked->id);
            }
            $now = CarbonImmutable::now();
            $locked->forceFill([
                'status' => $answer,
                'responded_at' => $now,
                'acceptance' => $this->evidence($full, $answer, $name, $who['via'] ?? 'link', [
                    ...($who['extra'] ?? []),
                    'user_id' => $who['user_id'] ?? null,
                    'ip' => mb_substr($who['ip'], 0, 64), 'user_agent' => mb_substr($who['user_agent'], 0, 300),
                    'signature' => $answer === Quote::ACCEPTED ? $input['signature'] : null, 'terms_accepted' => $answer === Quote::ACCEPTED,
                    'terms_file' => $answer === Quote::ACCEPTED ? $this->termsEvidence($full) : null,
                    'reason' => $answer === Quote::REJECTED ? trim(mb_substr((string) $input['reason'], 0, 1000)) : null,
                ]),
            ])->save();
            $this->audit->record($answer === Quote::ACCEPTED ? 'offerte_akkoord_klant' : 'offerte_afgewezen_klant', null, ['quote' => $locked->id, 'number' => $locked->number]);

            return $this->book->fresh($locked->id);
        });
        if ($answer === Quote::ACCEPTED) {
            QuoteAccepted::dispatch($done->id, null);
        } else {
            QuoteDeclined::dispatch($done->id);
        }

        return $done;
    }

    /** Archives a quote or takes it back from the archive. */
    public function archive(Quote $quote, bool $archived, User $actor): Quote
    {
        $quote->forceFill(['archived_at' => $archived ? CarbonImmutable::now() : null])->save();
        $this->audit->record($archived ? 'offerte_gearchiveerd' : 'offerte_teruggezet', $actor->id, ['quote' => $quote->id, 'number' => $quote->number]);

        return $this->book->fresh($quote->id);
    }

    /**
     * Deletes a quote (soft: the number never comes back). An accepted quote needs its number as confirmation; a quote
     * with an invoice stays.
     *
     * @throws QuoteRefused
     */
    public function delete(Quote $quote, ?string $confirm, bool $hasInvoice, User $actor): void
    {
        if ($hasInvoice) {
            throw QuoteRefused::text('has_invoice');
        }
        if ($quote->status === Quote::ACCEPTED && trim((string) $confirm) !== $quote->number) {
            throw QuoteRefused::text('confirm_required', ['number' => $quote->number]);
        }
        $quote->forceFill(['deleted_at' => CarbonImmutable::now(), 'share_hash' => null, 'share_token_sealed' => null])->save();
        $this->audit->record('offerte_verwijderd', $actor->id, ['quote' => $quote->id, 'number' => $quote->number]);
    }

    /** Brings a deleted quote back as it was. Its public link was withdrawn for good, so the customer needs a new one. */
    public function restore(Quote $quote, User $actor): void
    {
        $quote->forceFill(['deleted_at' => null])->save();
        $this->audit->record('offerte_teruggehaald', $actor->id, ['quote' => $quote->id, 'number' => $quote->number]);
    }

    /**
     * Makes a concept or sent quote valid for the usual number of days from today; a later date stays. False when the
     * quote was answered already.
     */
    public function extend(Quote $quote, User $actor): bool
    {
        $until = CarbonImmutable::now('Europe/Amsterdam')->startOfDay()->addDays($this->settings->get()['valid_days'])->toDateString();

        return DB::transaction(function () use ($quote, $actor, $until): bool {
            $locked = $this->book->lock($quote->id);
            if ($locked->acceptance !== null || ! in_array($locked->status, [Quote::DRAFT, Quote::SENT], true)) {
                return false;
            }
            if ($locked->valid_until->toDateString() < $until) {
                $before = $locked->valid_until->toDateString();
                $locked->forceFill(['valid_until' => $until])->save();
                $this->audit->record('offerte_verlengd', $actor->id, ['quote' => $locked->id, 'number' => $locked->number, 'before' => $before, 'after' => $until]);
            }

            return true;
        });
    }

    /** No reminder for this quote, or the usual ones again. */
    public function muteFollowUp(Quote $quote, bool $off, User $actor): void
    {
        $quote->forceFill(['followup_off' => $off])->save();
        $this->audit->record($off ? 'offerte_herinnering_uit' : 'offerte_herinnering_aan', $actor->id, ['quote' => $quote->id, 'number' => $quote->number]);
    }

    /**
     * The customer asks for a new quote on the expired page. Asking twice changes nothing and sends no second mail.
     *
     * @throws QuoteRefused
     */
    public function requestRenewal(Quote $quote): Quote
    {
        $asked = DB::transaction(function () use ($quote): bool {
            $locked = $this->book->lock($quote->id);
            if (! $locked->canRequestRenewal()) {
                throw QuoteRefused::text('not_open');
            }
            if ($locked->renewalRequested()) {
                return false;
            }
            $locked->forceFill(['renewal_requested_at' => CarbonImmutable::now()])->save();
            $this->audit->record('offerte_nieuwe_gevraagd', null, ['quote' => $locked->id, 'number' => $locked->number]);

            return true;
        });
        if ($asked) {
            // The request is stored and on the dashboard: a mail that cannot be queued is no error for the customer.
            rescue(fn () => $this->notifier->renewalRequested($quote->id));
        }

        return $this->book->fresh($quote->id);
    }

    /** Remembers that the quote was mailed; a concept becomes sent. */
    public function markSent(Quote $quote, string $to): void
    {
        Quote::query()->whereKey($quote->id)->update([
            'sent_at' => CarbonImmutable::now(), 'sent_to' => mb_substr($to, 0, 400), 'send_error' => null,
            // A quote sent again starts its follow-up over (ADR 0133).
            'followup_count' => 0, 'followup_at' => null,
            'status' => DB::raw("CASE WHEN status = 'concept' THEN 'verzonden' ELSE status END"),
        ]);
    }

    /**
     * The version of the general terms the customer agreed to; null when none is set for this kind of quote.
     *
     * @return array<string, mixed>|null
     */
    private function termsEvidence(Quote $quote): ?array
    {
        $file = QuoteTermsFiles::current($quote->kind);

        return $file === null ? null : [...QuoteTermsFiles::view($file), 'hash' => $file->content_hash];
    }

    /**
     * The evidence of an answer.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function evidence(Quote $quote, string $answer, string $name, string $via, array $extra): array
    {
        $options = [];
        foreach ($quote->lines as $line) {
            if ($line->optional && $line->selected) {
                $options[] = $line->line_key;
            }
        }

        return [
            'answer' => $answer,
            'name' => mb_substr($name, 0, 120),
            'at' => CarbonImmutable::now()->toIso8601ZuluString(),
            'via' => $via,
            'user_id' => null,
            'ip' => null,
            'user_agent' => null,
            'signature' => null,
            'terms_accepted' => false,
            'reason' => null,
            ...$extra,
            'options' => $options,
            'excl_cents' => $quote->excl_cents,
            'total_cents' => $quote->total_cents,
            'payment_days' => $quote->payment_days,
            'content_hash' => QuoteBook::version($quote),
        ];
    }

    /** A drawn signature as a PNG data URL of reasonable size. */
    public static function validSignature(?string $dataUrl): bool
    {
        if ($dataUrl === null || strlen($dataUrl) > 400000 || preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $match) !== 1) {
            return false;
        }
        $bytes = base64_decode($match[1], true);

        return is_string($bytes) && strlen($bytes) > 100 && str_starts_with($bytes, "\x89PNG\r\n\x1a\n");
    }
}
