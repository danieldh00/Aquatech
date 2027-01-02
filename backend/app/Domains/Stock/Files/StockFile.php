<?php

namespace App\Domains\Stock\Files;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A file with a receipt, a purchase order or a freight invoice (Melding: TAK-0677). Exactly one of `batch`, `movement_id`,
 * `order_id` and `freight_invoice_id` is filled. `data` holds the encrypted file: select it only to send the file.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $batch
 * @property string|null $movement_id
 * @property string|null $order_id
 * @property string|null $freight_invoice_id
 * @property string $block
 * @property string $kind
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $content_hash
 * @property string $data
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 */
final class StockFile extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PURCHASE = 'inkoop';

    public const string FREIGHT = 'vracht';

    /** What a file can be, per block. */
    public const array KINDS = [
        self::PURCHASE => ['factuur', 'pakbon', 'orderbevestiging', 'overig'],
        self::FREIGHT => ['vrachtfactuur', 'vrachtbrief', 'overig'],
    ];

    /** The columns without the file itself. */
    public const array COLUMNS = ['id', 'batch', 'movement_id', 'order_id', 'freight_invoice_id', 'block', 'kind', 'name', 'size', 'created_by', 'created_at'];

    /** @var list<string> */
    protected $fillable = ['batch', 'movement_id', 'order_id', 'freight_invoice_id', 'block', 'kind', 'name', 'mime', 'size', 'content_hash', 'data', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
