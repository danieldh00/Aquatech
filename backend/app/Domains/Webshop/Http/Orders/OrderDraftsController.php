<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Orders\OrderDraft;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The concepts of sales orders (TAK-0040): list, open, save (new or changed) and discard. A concept belongs to the
 * organisation, so a colleague can finish it; it is not an order and has no number.
 */
final class OrderDraftsController
{
    public function index(): JsonResponse
    {
        $data = [];
        foreach (OrderDraft::query()->select(['id', 'source', 'customer_id', 'title', 'updated_at'])->orderByDesc('updated_at')->limit(100)->get() as $draft) {
            $data[] = self::summary($draft);
        }

        return new JsonResponse(['data' => $data]);
    }

    public function show(string $draft): JsonResponse
    {
        $found = OrderDraft::query()->select(['id', 'source', 'customer_id', 'title', 'data', 'updated_at'])->find($draft);
        if ($found === null) {
            return self::missing();
        }

        return new JsonResponse([...self::summary($found), 'data' => $found->data]);
    }

    public function store(SaveOrderDraftRequest $request, CustomerDirectory $customers): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $values = $request->draft();
        $values = $this->checked($values, $customers);
        $draft = new OrderDraft;
        $draft->forceFill([...$values, 'created_by' => $user->id])->save();

        return new JsonResponse(self::summary($draft), 201);
    }

    public function update(SaveOrderDraftRequest $request, string $draft, CustomerDirectory $customers): JsonResponse
    {
        $found = OrderDraft::query()->select(['id', 'tenant_id', 'source', 'customer_id', 'title', 'updated_at'])->find($draft);
        if ($found === null) {
            return self::missing();
        }
        $found->forceFill($this->checked($request->draft(), $customers))->save();

        return new JsonResponse(self::summary($found));
    }

    public function destroy(Request $request, string $draft): JsonResponse
    {
        $found = OrderDraft::query()->select(['id', 'tenant_id'])->find($draft);
        if ($found === null) {
            return self::missing();
        }
        $found->delete();

        return new JsonResponse(null, 204);
    }

    /**
     * A customer in a concept must be a customer of this organisation (never a foreign key to somebody else's).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function checked(array $values, CustomerDirectory $customers): array
    {
        $customer = $values['customer_id'];
        if (is_string($customer) && ! isset($customers->known([$customer])[$customer])) {
            $values['customer_id'] = null;
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(OrderDraft $draft): array
    {
        return [
            'id' => $draft->id,
            'source' => $draft->source,
            'customer_id' => $draft->customer_id,
            'title' => $draft->title,
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ];
    }

    private static function missing(): JsonResponse
    {
        return new JsonResponse(['message' => __('webshop.draft_not_found'), 'code' => 'not_found'], 404);
    }
}
