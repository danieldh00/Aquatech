<?php

namespace App\Domains\Planner;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Planner\Drawing\DrawingContact;
use App\Domains\Planner\Recognition\PlanRecognition;
use App\Domains\Quotes\Quote;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The irrigation plans of a customer under the AVG (Melding: TAK-0188): plans linked to the customer, plans the
 * customer drew with their own account and plans behind a quote or work order of the customer (Melding: TAK-0531). Exported, and on erasure the name and address (also in the drawing's meta),
 * the background image (a photo or map of the garden) and the customer's review question are erased and the contact
 * details of a submitted drawing are deleted, and so is the picture kept to measure the plan recognition. The timeline keeps who changed what and when, without the title and the
 * copies of the drawing, which hold the same name and address. The drawing itself (areas, sprinklers, zones) stays.
 */
final class PlanPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    /** The title of an erased plan and of the steps in its timeline. */
    private const string ANONYMOUS_TITLE = 'Ontwerp (verwijderde persoon)';

    /** The keys in `data.meta` that hold who and where. */
    private const array META_KEYS = ['name', 'customer', 'address', 'email', 'phone'];

    public function tables(): array
    {
        return ['plans', 'plan_drawing_contacts', 'plan_history', 'plan_recognitions'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        foreach ($this->query($customer)->select(['id', 'title', 'customer_name', 'address', 'review_status', 'review_question', 'created_at'])
            ->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get() as $plan) {
            $rows[] = [$plan->title, $plan->customer_name, $plan->address, $plan->review_status, $plan->review_question, $plan->created_at?->toIso8601String()];
        }
        $contacts = [];
        foreach (DrawingContact::query()->whereIn('plan_id', $this->query($customer)->select('id'))->orderBy('created_at')->limit(self::EXPORT_LIMIT)
            ->get(['id', 'name', 'email', 'phone', 'address', 'question', 'consent_at']) as $contact) {
            $contacts[] = [$contact->name, $contact->email, $contact->phone, $contact->address, $contact->question, $contact->consent_at->toIso8601String()];
        }

        return [
            new PersonSheet('Beregeningsplannen', ['Titel', 'Klant', 'Adres', 'Beoordeling', 'Vraag bij beoordeling', 'Aangemaakt'], $rows),
            new PersonSheet('Ingestuurde tekeningen', ['Naam', 'E-mailadres', 'Telefoon', 'Adres', 'Vraag', 'Toestemming gegeven op'], $contacts),
        ];
    }

    public function blockers(Customer $customer): array
    {
        return [];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        return self::scrub(PersonScrub::strings($this->query($customer)->pluck('id')->all()));
    }

    /**
     * Anonymises these plans, for customers and for visitors without a customer card alike.
     *
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    public static function scrub(array $ids): array
    {
        $contacts = PersonScrub::count(DrawingContact::query()->whereIn('plan_id', $ids)->delete());
        $history = PlanHistory::query()->whereIn('plan_id', $ids)
            ->update(['snapshot' => null, 'title' => self::ANONYMOUS_TITLE, 'summary' => '{}']);
        PlanRecognition::query()->whereIn('plan_id', $ids)
            ->update(['corpus_image' => null, 'corpus_width' => null, 'corpus_height' => null, 'corpus_final' => null]);
        $count = 0;
        foreach (Plan::query()->whereIn('id', $ids)->select(['id', 'data'])->get() as $plan) {
            $data = $plan->data;
            if (isset($data['meta']) && is_array($data['meta'])) {
                foreach (self::META_KEYS as $key) {
                    if (array_key_exists($key, $data['meta'])) {
                        $data['meta'][$key] = match ($key) {
                            'name' => self::ANONYMOUS_TITLE,
                            'customer' => CustomerRecordSource::ANONYMOUS_NAME,
                            default => '',
                        };
                    }
                }
            }
            $plan->forceFill([
                'title' => self::ANONYMOUS_TITLE,
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME, 'address' => '', 'background' => null,
                'review_question' => '', 'data' => $data,
            ])->save();
            $count++;
        }

        return ['plans' => $count, 'plan_drawing_contacts' => $contacts, 'plan_history' => $history];
    }

    /**
     * The plans linked to the customer, drawn by the customer's own account or behind a quote or work order of the customer, also
     * archived and deleted ones. A plan of another customer stays out, and so does a plan that is behind the quotes of several
     * customers while the name on it is not this customer's.
     *
     * @return Builder<Plan>
     */
    private function query(Customer $customer): Builder
    {
        $accountId = PersonScrub::accountId($customer);

        return Plan::query()->where(static function (Builder $query) use ($customer, $accountId): void {
            $query->where('customer_id', $customer->id);
            if ($accountId !== null) {
                $query->orWhere('owner_id', $accountId);
            }
            $names = array_values(array_unique(array_map(static fn (?string $name): string => mb_strtolower((string) $name), array_filter([$customer->name, $customer->company_name], static fn (?string $name): bool => trim((string) $name) !== ''))));
            $query->orWhere(static fn (Builder $linked): Builder => $linked->whereNull('customer_id')
                ->where(static fn (Builder $either): Builder => $either
                    ->whereIn('id', Quote::query()->where('customer_id', $customer->id)->whereNotNull('plan_id')->select('plan_id'))
                    ->orWhereIn('id', WorkOrder::query()->where('customer_id', $customer->id)->whereNotNull('plan_id')->select('plan_id')))
                ->where(static fn (Builder $own): Builder => $own
                    ->whereIn(DB::raw('lower(customer_name)'), $names)
                    ->orWhere(static fn (Builder $alone): Builder => $alone
                        ->whereNotIn('id', Quote::query()->where('customer_id', '!=', $customer->id)->whereNotNull('plan_id')->select('plan_id'))
                        ->whereNotIn('id', WorkOrder::query()->where('customer_id', '!=', $customer->id)->whereNotNull('plan_id')->select('plan_id')))));
        });
    }
}
