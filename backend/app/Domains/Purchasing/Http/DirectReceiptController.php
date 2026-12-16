<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\Quantity;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Goods that arrived without a purchase order, received in the orderpick app (Melding: TAK-0093, from TAK-0020): the
 * suppliers to choose from, the article a scan points at and the receipt itself. The receipt is the existing "receive
 * at once" flow (a slip with origin `ontvangst`, booked all or nothing); prices fall back to the supplier or article
 * price as on Inkoop, so no price is asked or shown here. Freight is added later on the slip under Inkoop.
 */
final class DirectReceiptController
{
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
            ->where(fn ($match) => $match->where('ean', $code)->orWhereRaw('upper(code) = ?', [$code]))
            ->orderBy('code')->first();
        if ($article === null) {
            return new JsonResponse(['article' => null], 200, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse(['article' => ['id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'unit' => $article->unit]], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Books the receipt: one slip of origin `ontvangst` with the counted lines. The answer has no prices.
     */
    public function store(Request $request, PurchaseOrders $orders, AuditLog $audit): JsonResponse
    {
        $input = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'lines' => ['required', 'array', 'min:1', 'max:'.PurchaseOrders::MAX_LINES],
            'lines.*' => ['array:article_id,quantity'],
            'lines.*.article_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:'.OrderRequest::QUANTITY, 'not_regex:/^0+(\.0+)?$/'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $lines = [];
        /** @var list<array{article_id: string, quantity: string}> $given */
        $given = $input['lines'];
        foreach ($given as $line) {
            $lines[] = ['article_id' => $line['article_id'], 'quantity' => $line['quantity'], 'unit_cost_cents' => null, 'supplier_sku' => ''];
        }
        $order = $orders->createReceived([
            'supplier_id' => $input['supplier_id'],
            'expected_on' => null,
            'notes' => 'Ontvangen zonder inkooporder (orderpick-app)',
            'supplier_reference' => is_string($input['supplier_reference'] ?? null) ? trim($input['supplier_reference']) : '',
            'lines' => $lines,
        ], $actor->id);
        $pieces = 0;
        foreach ($lines as $line) {
            $pieces += Quantity::toUnits($line['quantity']);
        }
        $audit->record('orderpick.goods_received', $actor->id, ['order' => $order->number, 'direct' => true, 'lines' => count($lines), 'pieces' => Quantity::format($pieces)]);

        return new JsonResponse(['number' => $order->number, 'pieces' => Quantity::format($pieces), 'lines' => count($lines)], 201, ['Cache-Control' => 'no-store']);
    }
}
