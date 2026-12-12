<?php

namespace App\Domains\Stock\Freight;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The share of a freight invoice in one received layer (cents).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property string $layer_id
 * @property string $article_id
 * @property int $amount_cents
 * @property CarbonImmutable $created_at
 */
final class FreightInvoiceLayer extends Model
{
    use BelongsToTenant, HasUuids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['invoice_id', 'layer_id', 'article_id', 'amount_cents', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'amount_cents' => 'integer'];
    }
}
