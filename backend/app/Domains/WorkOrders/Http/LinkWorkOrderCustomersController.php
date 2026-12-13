<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/workorders/link-customers (rights `werkorders` and `klanten`): links the work orders without a customer
 * record to a customer when the name fits exactly one customer (name or company, case-insensitive). The rest stays
 * unlinked; the answer counts what was linked, what was ambiguous and what had no match.
 */
final class LinkWorkOrderCustomersController
{
    public function __construct(private readonly AuditLog $audit) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $byName = [];
        foreach (Customer::query()->whereNull('archived_at')->get(['id', 'name', 'company_name']) as $customer) {
            foreach ([$customer->name, $customer->company_name] as $name) {
                $key = mb_strtolower(trim((string) $name));
                if ($key !== '') {
                    $byName[$key][$customer->id] = true;
                }
            }
        }
        $result = ['linked' => 0, 'ambiguous' => 0, 'unmatched' => 0];
        $open = WorkOrder::query()->select(['id', 'customer_name'])->whereNull('deleted_at')->whereNull('archived_at')->whereNull('customer_id')->where('customer_name', '!=', '')->get();
        $perCustomer = [];
        foreach ($open as $workOrder) {
            $matches = array_keys($byName[mb_strtolower(trim($workOrder->customer_name))] ?? []);
            if (count($matches) === 1) {
                $perCustomer[$matches[0]][] = $workOrder->id;
            } elseif ($matches === []) {
                $result['unmatched']++;
            } else {
                $result['ambiguous']++;
            }
        }
        DB::transaction(function () use ($perCustomer, &$result): void {
            foreach ($perCustomer as $customerId => $ids) {
                $result['linked'] += WorkOrder::query()->whereIn('id', $ids)->whereNull('customer_id')->update(['customer_id' => $customerId]);
            }
        });
        $this->audit->record('werkorders_klanten_gekoppeld', $user->id, $result);

        return new JsonResponse([...$result, 'unlinked' => ListWorkOrdersController::counts()['unlinked']]);
    }
}
