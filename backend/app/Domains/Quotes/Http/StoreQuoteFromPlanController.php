<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanStore;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteFromPlan;
use App\Domains\Quotes\QuoteRefused;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/quotes/from-plan {plan_id}: the button "Offerte maken van dit plan" in the planner (ADR 0070). Makes a concept
 * of the kind Installatie from an approved plan the user may see (own plans, or all with `plannen.alle`): the material and
 * work of the plan wait in "Nog in te delen" (ADR 0172), the customer is that of the plan, linked to the plan. Answers 201 with the quote.
 */
final class StoreQuoteFromPlanController
{
    public function __invoke(QuoteFromPlanRequest $request, PlanStore $plans, QuoteFromPlan $fromPlan, QuoteBook $book, QuoteAccess $access, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        $plan = $user->hasRight('plannen.inzien') ? $plans->find($user, $request->string('plan_id')->toString()) : null;
        if ($plan === null) {
            throw new QuoteRefused('Geen plan met dit id gevonden.', 404, 'plan_not_found');
        }
        if ($plan->review_status !== Plan::APPROVED) {
            throw new QuoteRefused('Een offerte kan pas als het plan is goedgekeurd.', 409, 'plan_not_approved');
        }
        $customer = $plan->customer_id === null ? null
            : Customer::query()->select(Customer::COLUMNS)->whereKey($plan->customer_id)->whereNull('anonymized_at')->first();
        $converted = $fromPlan->parts($plan, $customer?->id);
        if (isset($converted['problems'])) {
            throw new QuoteRefused('Dit plan kan niet omgezet worden: '.implode(' ', $converted['problems']), 422, 'plan_unusable');
        }

        $draft = [
            'customer_id' => $customer?->id,
            'title' => $plan->title !== '' ? $plan->title : 'Beregening',
            'customer' => $customer === null
                ? ['name' => $plan->customer_name !== '' ? $plan->customer_name : null, 'address' => $plan->address !== '' ? $plan->address : null]
                : [
                    'name' => $customer->company_name ?? $customer->name, 'contact' => $customer->company_name === null ? null : $customer->name,
                    'address' => $customer->address, 'email' => $customer->email, 'phone' => $customer->phone,
                ],
            'plan_id' => $plan->id, 'plan_title' => $plan->title,
            'internal_note' => $converted['warnings'] === [] ? null : implode("\n", $converted['warnings']),
            'kind' => Quote::INSTALLATION,
            'installation' => ['unplaced' => $converted['parts'], 'plan' => QuoteFromPlan::quantities($converted['parts'])],
            'lines' => [],
        ];
        $quote = $book->create($draft, $user->id);
        $audit->record('offerte_uit_plan', $user->id, ['quote' => $quote->id, 'number' => $quote->number, 'plan' => $plan->id, 'parts' => count($converted['parts'])]);

        return new JsonResponse([...$access->payload($quote->id, $user), 'warnings' => $converted['warnings']], 201);
    }
}
