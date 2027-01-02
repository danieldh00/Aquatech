<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An article of the catalogue (ADR 0023). An article group (is_group) has options and sub-articles; a sub-article
 * (group_id) is an ordinary orderable article. Amounts in whole cents excluding VAT. The code never changes.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string $name
 * @property string $unit
 * @property string|null $ean
 * @property string $manufacturer_code "Fabrikantcode": the number of the manufacturer, not of a supplier (Melding: TAK-0643)
 * @property string $description
 * @property string $notes
 * @property string|null $category_id
 * @property string|null $main_group_id
 * @property string|null $sub_group_id
 * @property bool $is_group
 * @property string|null $group_id
 * @property list<array{name: string, values: list<string>}> $options
 * @property array<string, string> $sub_values
 * @property int $vat_rate
 * @property string $revenue_group
 * @property int|null $cost_price_cents
 * @property int|null $transport_cost_cents
 * @property int|null $price_proposal_dismissed_cents proposed price the user chose to ignore (Negeren, TAK-0165)
 * @property bool $supplier_delivers
 * @property bool $phase_out "Uitlopend": sold until the stock is gone, never bought again (Melding: TAK-0589)
 * @property bool $phase_out_archived archived by the app because of that (PhaseOut), so it also comes back by itself
 * @property int $sub_sort order of a sub-article in its group, set by dragging (0 = not set)
 * @property string $stock_display
 * @property int|null $stock_display_days
 * @property int|null $stock_display_days_min
 * @property int|null $sale_price_cents
 * @property int|null $business_price_cents
 * @property bool $no_customer_discount
 * @property int|null $install_minutes_hundredths installation time per unit in hundredths of a minute; null = the category decides
 * @property string $price_mode
 * @property string|null $price_factor
 * @property int $composition_fixed_cents fixed amount on top of the parts in price mode `onderdelen` (Melding: TAK-0373)
 * @property int|null $weight_grams
 * @property string|null $unit_content
 * @property bool $stock_managed
 * @property list<array{name: string, value: string}> $specifications
 * @property list<array{name: string, value: string, source: string, quote: string}> $specifications_draft
 * @property list<array{method: string, min_qty: int, max_qty: int|null}> $delivery_rules
 * @property int|null $lead_days_min
 * @property int|null $lead_days_max
 * @property list<array<string, mixed>> $shipping_specs
 * @property bool $shipping_class_auto
 * @property CarbonImmutable|null $specs_looked_up_at
 * @property CarbonImmutable|null $related_looked_up_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Article extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PRICE_FIXED = 'vast';

    public const string PRICE_FACTOR = 'factor';

    /** The sale price of a composed product is the sum of its parts plus a fixed amount; the database keeps it (ADR 0174). */
    public const string PRICE_PARTS = 'onderdelen';

    /** VAT rates an article can have. */
    public const array VAT_RATES = [21, 9, 0];

    /**
     * The Kostprijs per unit (Melding: TAK-0165): the most recent net purchase price plus the inbound transport per unit
     * from the last delivery. Without transport it is the purchase price; without a purchase price there is none. The
     * price factor and the margin work on this; stock value and cost of goods sold keep the FIFO layer cost.
     */
    public static function landedCost(?int $costCents, ?int $transportCents): ?int
    {
        return $costCents === null ? null : $costCents + max(0, $transportCents ?? 0);
    }

    /** How the stock shows in the shop; `auto` follows the stock and shows the quantity (a sub-article then follows its group); met_aantal and samengesteld were removed (TAK-0156). */
    public const array STOCK_DISPLAYS = ['auto', 'op_voorraad', 'nalevering', 'niet_leverbaar'];

    /** The fields that can be changed after creation (the code, kind and group type stay). */
    public const array EDITABLE = [
        'name', 'unit', 'ean', 'description', 'notes', 'category_id', 'options', 'vat_rate', 'revenue_group',
        'cost_price_cents', 'sale_price_cents', 'business_price_cents', 'price_mode', 'price_factor', 'weight_grams',
        'unit_content', 'stock_managed', 'specifications', 'transport_cost_cents', 'stock_display', 'stock_display_days', 'stock_display_days_min', 'supplier_delivers', 'phase_out',
        'no_customer_discount', 'install_minutes_hundredths', 'composition_fixed_cents',
    ];

    /** @var list<string> */
    protected $fillable = self::EDITABLE;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_group' => 'boolean',
            'options' => 'array',
            'sub_values' => 'array',
            'vat_rate' => 'integer',
            'cost_price_cents' => 'integer',
            'transport_cost_cents' => 'integer',
            'price_proposal_dismissed_cents' => 'integer',
            'stock_display_days' => 'integer',
            'stock_display_days_min' => 'integer',
            'sub_sort' => 'integer',
            'sale_price_cents' => 'integer',
            'business_price_cents' => 'integer',
            'price_factor' => 'decimal:4',
            'composition_fixed_cents' => 'integer',
            'weight_grams' => 'integer',
            'unit_content' => 'decimal:4',
            'stock_managed' => 'boolean',
            'no_customer_discount' => 'boolean',
            'install_minutes_hundredths' => 'integer',
            'supplier_delivers' => 'boolean',
            'phase_out' => 'boolean',
            'phase_out_archived' => 'boolean',
            'specifications' => 'array',
            'specifications_draft' => 'array',
            'delivery_rules' => 'array',
            'shipping_specs' => 'array',
            'shipping_class_auto' => 'boolean',
            'lead_days_min' => 'integer',
            'lead_days_max' => 'integer',
            'specs_looked_up_at' => 'immutable_datetime',
            'related_looked_up_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Whether stock may still be booked: active, or archived by the app because it was sold out (Melding: TAK-0589). Such an
     * article comes back when goods come in, so a receipt, return or count must be possible.
     */
    public function isBookable(): bool
    {
        return $this->archived_at === null || $this->phase_out_archived;
    }

    /**
     * @param  Builder<Article>  $query
     */
    #[Scope]
    protected function bookable(Builder $query): void
    {
        $query->where(static fn (Builder $open): Builder => $open->whereNull('archived_at')->orWhere('phase_out_archived', true));
    }

    /**
     * Articles with one of these values in the column, also a sub-article that has none of its own and takes it from its
     * article group: most sub-articles carry no category themselves (Melding: TAK-0675).
     *
     * @param  Builder<Article>  $query
     * @param  'category_id'|'main_group_id'  $column
     * @param  list<string>  $values
     */
    #[Scope]
    protected function ownOrOfGroup(Builder $query, string $column, array $values): void
    {
        $query->where(static fn (Builder $scope): Builder => $scope->whereIn($column, $values)
            ->orWhere(static fn (Builder $sub): Builder => $sub->whereNull($column)->whereIn('group_id', self::query()->whereIn($column, $values)->select('id'))));
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function subItems(): HasMany
    {
        return $this->hasMany(Article::class, 'group_id');
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function articleGroup(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'group_id');
    }

    /**
     * @return HasMany<ArticleAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(ArticleAlias::class)->orderBy('alias');
    }

    /**
     * @return HasMany<ArticleRelated, $this>
     */
    public function related(): HasMany
    {
        return $this->hasMany(ArticleRelated::class)->orderBy('sort');
    }

    /**
     * @return HasMany<ArticleSupplier, $this>
     */
    public function supplierLinks(): HasMany
    {
        return $this->hasMany(ArticleSupplier::class)->orderByDesc('preferred')->orderBy('created_at');
    }

    /**
     * @return HasMany<ArticlePackaging, $this>
     */
    public function packagings(): HasMany
    {
        return $this->hasMany(ArticlePackaging::class)->orderBy('sort')->orderBy('factor');
    }
}
