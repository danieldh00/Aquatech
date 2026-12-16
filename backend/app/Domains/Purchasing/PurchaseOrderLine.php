<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A line of a purchase order with a snapshot of the article. Quantities are numeric(14,4) strings; use Quantity to
 * calculate with them.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string $article_id
 * @property int $position
 * @property string $code
 * @property string $name
 * @property string $unit
 * @property string $supplier_sku
 * @property string $quantity
 * @property int|null $unit_cost_cents
 * @property string $received_quantity
 * @property string $pack_name
 * @property int|null $pack_qty
 * @property string $supplier_product_name
 * @property string $supplier_note
 */
final class PurchaseOrderLine extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['order_id', 'article_id', 'position', 'code', 'name', 'unit', 'supplier_sku', 'quantity', 'unit_cost_cents', 'received_quantity', 'pack_name', 'pack_qty', 'supplier_product_name', 'supplier_note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'unit_cost_cents' => 'integer',
            'pack_qty' => 'integer',
            'quantity' => 'decimal:4',
            'received_quantity' => 'decimal:4',
        ];
    }

    public function quantityUnits(): int
    {
        return Quantity::toUnits($this->quantity);
    }

    public function receivedUnits(): int
    {
        return Quantity::toUnits($this->received_quantity);
    }

    /**
     * The number of packs of a pack line (Melding: TAK-0030): quantity divided by the pieces per pack, in ten-thousandths.
     * Null for a plain line or when the quantity is no whole number of packs (then the screen shows pieces).
     */
    public function packCountUnits(): ?int
    {
        if ($this->pack_name === '' || $this->pack_qty === null || $this->pack_qty < 2) {
            return null;
        }
        $perPack = $this->pack_qty * Quantity::SCALE;

        return $this->quantityUnits() % $perPack === 0 ? intdiv($this->quantityUnits(), $perPack) * Quantity::SCALE : null;
    }

    /** What is still to come, never below zero. */
    public function openUnits(): int
    {
        return max(0, $this->quantityUnits() - $this->receivedUnits());
    }
}
