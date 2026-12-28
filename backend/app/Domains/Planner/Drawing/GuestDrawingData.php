<?php

namespace App\Domains\Planner\Drawing;

use App\Domains\Klanten\PersonData\GuestDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanPersonData;
use App\Domains\Quotes\Quote;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The drawings a visitor without a customer card submitted (ADR 0078) under the AVG (Melding: TAK-0531), found by the e-mail
 * address in the contact details. Same anonymising as for a customer (PlanPersonData): the drawing itself stays. Also the
 * retention of drawings that were handled; drawings nobody handled go sooner, see `DrawingSubmissions::pruneStale()`.
 */
final class GuestDrawingData implements GuestDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function sheets(string $email): array
    {
        $plans = $this->plans()->whereIn('id', $this->contacts($email)->select('plan_id'))->get(['id', 'title', 'review_status'])->keyBy('id');
        $rows = [];
        foreach ($this->contacts($email)->whereIn('plan_id', $plans->keys())->orderBy('created_at')->limit(self::EXPORT_LIMIT)
            ->get(['id', 'plan_id', 'name', 'email', 'phone', 'address', 'question', 'consent_at']) as $contact) {
            $plan = $plans->get($contact->plan_id);
            $rows[] = [$plan?->title, $plan?->review_status, $contact->name, $contact->email, $contact->phone, $contact->address, $contact->question, $contact->consent_at->toIso8601String()];
        }

        return [new PersonSheet('Gasttekeningen', ['Titel', 'Beoordeling', 'Naam', 'E-mailadres', 'Telefoon', 'Adres', 'Vraag', 'Toestemming gegeven op'], $rows)];
    }

    public function blockers(string $email): array
    {
        return [];
    }

    public function anonymize(string $email): array
    {
        return PlanPersonData::scrub(PersonScrub::strings($this->plans()->whereIn('id', $this->contacts($email)->select('plan_id'))->pluck('id')->all()));
    }

    /**
     * Anonymises submitted drawings nobody touched for `$days` days and that led to no quote or work order (0 = never).
     *
     * @return array<string, int> counts per kind
     */
    public function applyRetention(int $days): array
    {
        if ($days <= 0) {
            return [];
        }

        return DB::transaction(fn (): array => PlanPersonData::scrub(PersonScrub::strings($this->plans()
            ->where('submitted_via', DrawingSubmissions::VIA)->where('updated_at', '<', now()->subDays($days))
            ->whereIn('id', DrawingContact::query()->select('plan_id'))
            ->whereNotIn('id', Quote::query()->whereNotNull('plan_id')->select('plan_id'))
            ->whereNotIn('id', WorkOrder::query()->whereNotNull('plan_id')->select('plan_id'))
            ->pluck('id')->all())));
    }

    /**
     * The plans without a customer card, also archived and deleted ones.
     *
     * @return Builder<Plan>
     */
    private function plans(): Builder
    {
        return Plan::query()->whereNull('customer_id');
    }

    /**
     * @return Builder<DrawingContact>
     */
    private function contacts(string $email): Builder
    {
        return DrawingContact::query()->whereRaw('lower(email) = ?', [$email]);
    }
}
