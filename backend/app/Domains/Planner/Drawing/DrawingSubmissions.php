<?php

namespace App\Domains\Planner\Drawing;

use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanBackground;
use App\Domains\Planner\PlanStore;
use App\Domains\Settings\CompanyProfile;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Drawings submitted without an account (ADR 0078, as drawings.js of the old application): the planner runs in the
 * browser of the visitor and only the submission reaches the server. The plan has no owner, comes in for review and
 * carries the contact details apart. Ceilings: 30 per organisation per day and 40 MB waiting in total; a drawing nobody
 * handled within 60 days is removed (AVG).
 */
final class DrawingSubmissions
{
    public const int PER_DAY = 30;

    public const int MAX_PENDING_BYTES = 40 * 1024 * 1024;

    public const int RETENTION_DAYS = 60;

    public const string VIA = 'openbaar';

    public function __construct(private readonly PlanStore $plans, private readonly CompanyProfile $company, private readonly Tenancy $tenancy) {}

    /** Whether waiting drawings plus this one stay under the ceiling. */
    public function hasRoom(int $bytes): bool
    {
        $waiting = Plan::query()->where('submitted_via', self::VIA)->where('review_status', Plan::IN_REVIEW)
            ->sum(DB::raw('pg_column_size(data) + coalesce(pg_column_size(background), 0)'));

        return (int) $waiting + $bytes <= self::MAX_PENDING_BYTES;
    }

    /** Takes one submission of today; false when the organisation reached its ceiling. */
    public function takeDaily(): bool
    {
        $key = 'planner:drawings-day:'.$this->tenancy->id().':'.now('Europe/Amsterdam')->format('Y-m-d');
        Cache::add($key, 0, now()->addDays(2));
        $count = Cache::increment($key);

        return ! is_int($count) || $count <= self::PER_DAY;
    }

    /**
     * Stores the drawing for review and mails the company.
     *
     * @param  array{name: string, email: string, phone: string, address: string, question: string}  $contact
     * @param  array<string, mixed>  $drawing
     * @return array{id: string, title: string, reference: string}
     */
    public function submit(array $contact, array $drawing): array
    {
        $background = $drawing['background'] ?? null;
        unset($drawing['background'], $drawing['serverId'], $drawing['calc']);
        $meta = is_array($drawing['meta'] ?? null) ? $drawing['meta'] : [];
        // Same cleaning as the contact fields: the title becomes the subject of the mail.
        $name = is_string($meta['name'] ?? null) ? trim((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $meta['name'])) : '';

        $plan = DB::transaction(function () use ($contact, $drawing, $background, $name): Plan {
            // One moment for request and last change: the cleanup keeps a plan touched after its review request.
            $requestedAt = now()->toImmutable();
            $plan = new Plan;
            $plan->forceFill([
                'owner_id' => null,
                'title' => mb_substr($name !== '' ? $name : "Tekening {$contact['name']}", 0, 120),
                'customer_name' => mb_substr($contact['name'], 0, 120),
                'address' => mb_substr($contact['address'], 0, 200),
                'data' => $drawing,
                'background' => PlanBackground::pack($background),
                'review_status' => Plan::IN_REVIEW,
                'review_question' => $contact['question'],
                'review_requested_at' => $requestedAt,
                'updated_at' => $requestedAt,
                'submitted_via' => self::VIA,
            ])->save();
            $row = new DrawingContact;
            $row->forceFill([...$contact, 'plan_id' => $plan->id, 'consent_at' => now()])->save();
            $this->plans->record($plan, null, 'ingediend', $drawing);

            return $plan;
        });

        $reference = strtoupper(substr($plan->id, 0, 8));
        $to = $this->company->get()['email'];
        if (filter_var($to, FILTER_VALIDATE_EMAIL) !== false) {
            Mail::to($to)->queue(new DrawingSubmittedMail($plan->title, $reference, $contact['name'], $contact['email'], $contact['phone'], $contact['address'], $contact['question']));
        }

        return ['id' => $plan->id, 'title' => $plan->title, 'reference' => $reference];
    }

    /**
     * Removes submitted drawings that still wait for a check 60 days after the review request (plan, contact and
     * recognitions go together). Same keep rules as plan-store.js of the old application: a plan touched after the
     * request, or one whose owner (or the plan itself) already has a quote past concept, is kept.
     */
    public function pruneStale(): int
    {
        $ids = Plan::query()->where('submitted_via', self::VIA)->where('review_status', Plan::IN_REVIEW)
            ->where('review_requested_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->whereColumn('updated_at', '<=', 'review_requested_at')
            ->whereNotExists(fn (Builder $quotes) => $quotes->selectRaw('1')->from('quotes')
                ->whereColumn('quotes.tenant_id', 'plans.tenant_id')
                ->where('quotes.status', '<>', 'concept')
                ->where(fn (Builder $link) => $link->whereColumn('quotes.owner_id', 'plans.owner_id')
                    ->orWhereColumn('quotes.plan_id', 'plans.id')))
            ->pluck('id');
        foreach ($ids as $id) {
            // Same as purging by hand: the timeline keeps no name or drawing (AVG).
            if (is_string($id)) {
                $this->plans->purge($id);
            }
        }

        return $ids->count();
    }
}
