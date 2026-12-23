<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanStore;
use App\Domains\Quotes\Installation\PlanUpdate;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\QuoteRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Bijwerken uit plan" on an Installatie quote (Melding: TAK-0366): `show` gives the differences, `store` takes them over.
 * Only with a plan the user may see. A sent quote becomes a concept again, so it has to be sent as a new version.
 */
final class QuotePlanUpdateController
{
    public function show(Request $request, Quote $quote, PlanStore $plans, PlanUpdate $update): JsonResponse
    {
        $plan = $this->plan(QuoteAccess::check($request, $quote), $quote, $plans);
        $changes = array_map(static fn (array $change): array => [
            'plan_key' => $change['plan_key'], 'description' => $change['description'], 'unit' => $change['unit'],
            'before' => InvoiceData::quantity($change['before_hundredths']), 'after' => InvoiceData::quantity($change['after_hundredths']),
        ], $update->changes($quote->load('lines'), $plan));

        return new JsonResponse(['changes' => $changes]);
    }

    public function store(Request $request, Quote $quote, PlanStore $plans, PlanUpdate $update, QuoteFlow $flow, QuoteAccess $access, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $plan = $this->plan($user, $quote, $plans);
        if ($quote->isLocked()) {
            throw QuoteRefused::text('locked');
        }
        // Together: changed content must never stay behind the link of a sent quote.
        $count = DB::transaction(static function () use ($update, $flow, $quote, $plan, $user): int {
            $changes = $update->apply($quote->load('lines'), $plan);
            if ($changes > 0 && $quote->status !== Quote::DRAFT) {
                $flow->setStatus($quote, Quote::DRAFT, null, $user);
            }

            return $changes;
        });
        $audit->record('offerte_bijgewerkt_uit_plan', $user->id, ['quote' => $quote->id, 'number' => $quote->number, 'plan' => $plan->id, 'changes' => $count]);

        return new JsonResponse($access->payload($quote->id, $user));
    }

    /**
     * @throws QuoteRefused
     */
    private function plan(User $user, Quote $quote, PlanStore $plans): Plan
    {
        if ($quote->plan_id === null || $quote->kind !== Quote::INSTALLATION) {
            throw QuoteRefused::text('no_plan', reason: 'no_plan');
        }
        $plan = $user->hasRight('plannen.inzien') ? $plans->find($user, $quote->plan_id) : null;

        return $plan ?? throw QuoteRefused::text('plan_gone', status: 404, reason: 'plan_gone');
    }
}
