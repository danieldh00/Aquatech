<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Ean;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\Quantity;
use App\Domains\Purchasing\ReceiptTurns;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Goods that arrived without a purchase order, received in the orderpick app (Melding: TAK-0093, from TAK-0020): the
 * suppliers to choose from, the article a scan points at and the receipt itself. The receipt is the existing "receive
 * at once" flow (a slip with origin `ontvangst`, booked all or nothing); prices fall back to the supplier or article
 * price as on Inkoop, so no price is asked or shown here. Freight is added later on the slip under Inkoop.
 */
final class DirectReceiptController
{
    public function __construct(private readonly ReceiptTurns $turns) {}

    /** The active suppliers, by name (id and name only). */
    public function suppliers(): JsonResponse
    {
        $data = [];
        foreach (Supplier::query()->select(['id', 'name'])->whereNull('archived_at')->orderBy('name')->get() as $supplier) {
            $data[] = ['id' => $supplier->id, 'name' => $supplier->name];
        }

        return new JsonResponse(['data' => $data], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * The article a scanned EAN or code points at; only an active, stock-keeping article that is not a group.
     */
    public function article(Request $request): JsonResponse
    {
        $code = mb_strtoupper(mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]/', '', $request->string('code')->toString())), 0, 80));
        $article = $code === '' ? null : Article::query()->select(['id', 'code', 'name', 'unit'])
            ->where('is_group', false)->where('stock_managed', true)->whereNull('archived_at')
            ->where(fn ($match) => $match->whereIn('ean', Ean::forms($code))->orWhereRaw('upper(code) = ?', [$code]))
            ->orderBy('code')->first();
        if ($article === null) {
            return new JsonResponse(['article' => null], 200, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse(['article' => ['id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'unit' => $article->unit]], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Books the receipt: one slip of origin `ontvangst` with the counted lines. The answer has no prices.
     */
    public function store(DirectReceiptRequest $request, PurchaseOrders $orders, AuditLog $audit): JsonResponse
    {
        $input = $request->validated();
        /** @var User $actor */
        $actor = $request->user();
        $supplierId = is_string($input['supplier_id']) ? $input['supplier_id'] : '';
        $reference = is_string($input['supplier_reference'] ?? null) ? trim($input['supplier_reference']) : '';
        /** @var list<array{article_id: string, quantity: string}> $given */
        $given = array_values(is_array($input['lines']) ? $input['lines'] : []);
        // A repeat of the same request (retry after a network error, double tap) must not book twice: the first answer is returned.
        $key = $request->header('Idempotency-Key');
        $cacheKey = is_string($key) && preg_match('/^[A-Za-z0-9-]{8,64}$/', $key) === 1 ? "direct-receipt:{$actor->id}:{$key}" : null;
        if ($cacheKey === null) {
            return $this->book($supplierId, $reference, $given, $actor, $orders, $audit);
        }
        $lock = Cache::lock($cacheKey.':lock', 30);
        if (! $lock->get()) {
            return new JsonResponse(['message' => 'Deze ontvangst wordt al verwerkt.', 'code' => 'busy'], 409);
        }
        try {
            $hash = hash('sha256', (string) json_encode([$supplierId, $reference, $given]));
            $earlier = Cache::get($cacheKey);
            if (is_array($earlier) && isset($earlier['hash'], $earlier['response'])) {
                if ($earlier['hash'] !== $hash) {
                    // The answer of the first receipt got lost and the list changed since: say that it was booked, so nobody books it again.
                    $number = is_array($earlier['response']) && is_string($earlier['response']['number'] ?? null) ? $earlier['response']['number'] : '';

                    return new JsonResponse(['message' => 'De vorige ontvangst is al geboekt als '.$number.'.', 'code' => 'already_booked', 'number' => $number, 'lines' => $earlier['lines'] ?? []], 409, ['Cache-Control' => 'no-store']);
                }

                return new JsonResponse($earlier['response'], 200, ['Cache-Control' => 'no-store']);
            }
            $response = $this->book($supplierId, $reference, $given, $actor, $orders, $audit);
            Cache::put($cacheKey, ['hash' => $hash, 'response' => $response->getData(true), 'lines' => $given], 86400);

            return $response;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<array{article_id: string, quantity: string}>  $given
     */
    private function book(string $supplierId, string $reference, array $given, User $actor, PurchaseOrders $orders, AuditLog $audit): JsonResponse
    {
        if (! Supplier::query()->whereKey($supplierId)->whereNull('archived_at')->exists()) {
            throw ValidationException::withMessages(['supplier_id' => 'Onbekende leverancier.']);
        }
        $lines = [];
        $ids = array_values(array_unique(array_column($given, 'article_id')));
        $valid = Article::query()->whereIn('id', $ids)->where('is_group', false)->where('stock_managed', true)->whereNull('archived_at')->count();
        if ($valid !== count($ids)) {
            throw ValidationException::withMessages(['lines' => 'Een artikel bestaat niet, is gearchiveerd of houdt geen voorraad bij.']);
        }
        foreach ($given as $line) {
            $lines[] = ['article_id' => $line['article_id'], 'quantity' => $line['quantity'], 'unit_cost_cents' => null, 'supplier_sku' => ''];
        }
        $order = $orders->createReceived([
            'supplier_id' => $supplierId,
            'expected_on' => null,
            'notes' => 'Ontvangen zonder inkooporder (orderpick-app)',
            'supplier_reference' => $reference,
            'lines' => $lines,
        ], $actor->id);
        $pieces = 0;
        foreach ($lines as $line) {
            $pieces += Quantity::toUnits($line['quantity']);
        }
        $audit->record('orderpick.goods_received', $actor->id, ['order' => $order->number, 'direct' => true, 'lines' => count($lines), 'pieces' => Quantity::format($pieces)]);

        return new JsonResponse(['number' => $order->number, 'pieces' => Quantity::format($pieces), 'lines' => count($lines), 'ready_orders' => $this->turns->after($order)], 201, ['Cache-Control' => 'no-store']);
    }
}
