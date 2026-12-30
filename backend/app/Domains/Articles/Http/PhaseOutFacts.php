<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Composition\Compositions;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockText;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * What somebody has to know before an article is phased out ("Uitlopend", Melding: TAK-0589): whether anything is left,
 * what is still on its way and which composed products need it. The screen asks for a confirmation with it.
 */
final class PhaseOutFacts
{
    public function __construct(private readonly StockLedger $stock, private readonly Compositions $compositions, private readonly Tenancy $tenancy) {}

    /**
     * @return array{no_stock: bool, purchase_orders: list<string>, used_in: list<string>}
     */
    public function of(string $articleId): array
    {
        $all = $this->ofAll([$articleId]);

        return ['no_stock' => $all['no_stock'] > 0, 'purchase_orders' => $all['purchase_orders'], 'used_in' => $all['used_in']];
    }

    /**
     * @param  list<string>  $articleIds
     * @return array{no_stock: int, purchase_orders: list<string>, used_in: list<string>} how many have no stock, and the numbers and codes
     */
    public function ofAll(array $articleIds): array
    {
        $left = array_filter($this->stock->snapshot($articleIds), static fn (array $level): bool => $level['on_hand'] > 0);
        $orders = DB::table('purchase_order_lines as line')->join('purchase_orders as orders', 'orders.id', '=', 'line.order_id')
            ->where('line.tenant_id', $this->tenancy->id())->where('orders.tenant_id', $this->tenancy->id())
            ->whereIn('orders.status', PurchaseOrder::OPEN_STATUSES)->whereIn('line.article_id', $articleIds)->whereColumn('line.received_quantity', '<', 'line.quantity')
            // An automatic proposal is not an order yet: the next refresh takes the article off it.
            ->whereNot(static fn (Builder $proposal): Builder => $proposal->where('orders.status', PurchaseOrder::CONCEPT)->where('orders.origin', PurchaseOrder::PROPOSAL))
            ->distinct()->orderBy('orders.number')->pluck('orders.number')->all();

        // The numbers belong to purchasing; without that right only that something is on its way.
        $user = Auth::user();
        if ($orders !== [] && ! ($user instanceof User && $user->hasRight('inkoop.inzien'))) {
            $orders = [StockText::get('phase_out_on_order')];
        }

        return [
            'no_stock' => count($articleIds) - count($left),
            'purchase_orders' => array_values(array_filter($orders, is_string(...))),
            'used_in' => array_values(array_unique(array_merge(...array_values($this->compositions->usedIn($articleIds))))),
        ];
    }
}
