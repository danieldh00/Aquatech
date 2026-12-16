<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ProjectLists\ProjectLists;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mijn account > Projectlijsten (TAK-0044): a signed-in business customer saves, reads, changes, copies and deletes
 * named carts. The customer comes from the shop session, never from the request; private customers get 403
 * `project_lists_business_only`. Prices in an answer are the current customer prices. A list of another customer is 404.
 */
final class ProjectListController
{
    public function __construct(
        private readonly ShopCustomers $customers,
        private readonly CustomerDirectory $directory,
        private readonly ProjectLists $lists,
        private readonly AuditLog $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        [, $customerId, $buyer] = $this->context($request);

        return $this->answer(['data' => $this->lists->overview($customerId, $buyer)]);
    }

    public function store(ProjectListRequest $request): JsonResponse
    {
        [$user, $customerId, $buyer] = $this->context($request);
        $changes = $request->changes();
        $id = $this->lists->create($customerId, $changes['name'] ?? '', $changes['note'] ?? null, $changes['lines'] ?? []);
        $this->audit->record('webshop.project_list_created', $user->id, ['list' => $id]);

        return $this->answer(['list' => $this->lists->show($customerId, $id, $buyer)], 201);
    }

    public function show(Request $request, string $list): JsonResponse
    {
        [, $customerId, $buyer] = $this->context($request);

        return $this->answer(['list' => $this->lists->show($customerId, $list, $buyer)]);
    }

    public function update(ProjectListRequest $request, string $list): JsonResponse
    {
        [, $customerId, $buyer] = $this->context($request);
        $this->lists->update($customerId, $list, $request->changes());

        return $this->answer(['list' => $this->lists->show($customerId, $list, $buyer)]);
    }

    public function copy(Request $request, string $list): JsonResponse
    {
        [, $customerId, $buyer] = $this->context($request);
        $id = $this->lists->copy($customerId, $list);

        return $this->answer(['list' => $this->lists->show($customerId, $id, $buyer)], 201);
    }

    public function destroy(Request $request, string $list): JsonResponse
    {
        [$user, $customerId] = $this->context($request);
        $this->lists->delete($customerId, $list);
        $this->audit->record('webshop.project_list_deleted', $user->id, ['list' => $list]);

        return $this->answer(['deleted' => true]);
    }

    /**
     * The signed-in account, its customer id and its buyer. Only a business customer qualifies.
     *
     * @return array{0: User, 1: string, 2: Buyer}
     */
    private function context(Request $request): array
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);
        $customer = $this->customers->ofUser($user->id);
        $profile = $customer === null ? null : $this->directory->pricingProfile($customer['id']);
        $buyer = $profile === null ? null : Buyer::fromProfile($profile);
        if ($customer === null || $buyer === null || ! $buyer->isBusiness()) {
            abort(403, __('webshop.project_lists_business_only'));
        }

        return [$user, $customer['id'], $buyer];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function answer(array $body, int $status = 200): JsonResponse
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store']);
    }
}
