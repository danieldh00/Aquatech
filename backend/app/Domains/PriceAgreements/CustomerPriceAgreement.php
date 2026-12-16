<?php

namespace App\Domains\PriceAgreements;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A custom agreement for one business customer (ADR 0150): on a category (discount or surcharge %) or on an article
 * (discount %, surcharge % or a fixed net price), optionally for a project and until a date. It goes before the
 * price group of the customer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $customer_id
 * @property string|null $category_id
 * @property string|null $article_id
 * @property string $kind
 * @property int|null $value_bp
 * @property int|null $net_price_cents
 * @property string|null $project
 * @property CarbonImmutable|null $valid_until
 * @property string|null $note
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class CustomerPriceAgreement extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'customer_price_agreements';

    public const string DISCOUNT = 'korting';

    public const string SURCHARGE = 'opslag';

    public const string NET = 'netto';

    public const array KINDS = [self::DISCOUNT, self::SURCHARGE, self::NET];

    /** The columns the price rules read. */
    public const array RULE_COLUMNS = ['id', 'category_id', 'article_id', 'kind', 'value_bp', 'net_price_cents', 'valid_until'];

    /** @var list<string> */
    protected $fillable = ['customer_id', 'category_id', 'article_id', 'kind', 'value_bp', 'net_price_cents', 'project', 'valid_until', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value_bp' => 'integer',
            'net_price_cents' => 'integer',
            'valid_until' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** The agreement as an adjustment, or null when its kind or value is broken. */
    public function adjustment(): ?Adjustment
    {
        return match ($this->kind) {
            self::DISCOUNT => $this->value_bp === null ? null : Adjustment::percent(-$this->value_bp),
            self::SURCHARGE => $this->value_bp === null ? null : Adjustment::percent($this->value_bp),
            self::NET => $this->net_price_cents === null ? null : Adjustment::net($this->net_price_cents),
            default => null,
        };
    }
}
