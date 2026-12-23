<?php

namespace App\Domains\Quotes\Terms;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of the general terms (PDF) of a kind of quote (ADR 0175). `data` holds the encrypted PDF: select it only
 * when the PDF itself is needed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $kind
 * @property int $version
 * @property string $name
 * @property int $size
 * @property string $content_hash
 * @property string $data
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class QuoteTermsFile extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns without the PDF itself. */
    public const array COLUMNS = ['id', 'kind', 'version', 'name', 'size', 'content_hash', 'created_at'];

    /** @var list<string> */
    protected $fillable = ['kind', 'version', 'name', 'size', 'content_hash', 'data', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['version' => 'integer', 'size' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
