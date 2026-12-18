<?php

namespace App\Domains\Planner;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Planner\Drawing\DrawingContact;
use Illuminate\Database\Eloquent\Builder;

/**
 * The irrigation plans of a customer under the AVG (Melding: TAK-0188): plans linked to the customer and plans the
 * customer drew with their own account. Exported, and on erasure the name and address (also in the drawing's meta),
 * the background image (a photo or map of the garden) and the customer's review question are erased and the contact
 * details of a submitted drawing are deleted. The drawing itself (areas, sprinklers, zones) stays.
 */
final class PlanPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    /** The keys in `data.meta` that hold who and where. */
    private const array META_KEYS = ['customer', 'address', 'email', 'phone'];

    public function tables(): array
    {
        return ['plans', 'plan_drawing_contacts'];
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
        $contacts = PersonScrub::count(DrawingContact::query()->whereIn('plan_id', $this->query($customer)->select('id'))->delete());
        $count = 0;
        foreach ($this->query($customer)->select(['id', 'data'])->get() as $plan) {
            $data = $plan->data;
            if (isset($data['meta']) && is_array($data['meta'])) {
                foreach (self::META_KEYS as $key) {
                    if (array_key_exists($key, $data['meta'])) {
                        $data['meta'][$key] = $key === 'customer' ? CustomerRecordSource::ANONYMOUS_NAME : '';
                    }
                }
            }
            $plan->forceFill([
                'title' => 'Ontwerp ('.mb_strtolower(CustomerRecordSource::ANONYMOUS_NAME).')',
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME, 'address' => '', 'background' => null,
                'review_question' => '', 'data' => $data,
            ])->save();
            $count++;
        }

        return ['plans' => $count, 'plan_drawing_contacts' => $contacts];
    }

    /**
     * The plans linked to the customer or drawn by the customer's own account, also archived and deleted ones.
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
        });
    }
}
