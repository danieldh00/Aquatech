<?php

namespace App\Domains\Quotes;

use App\Domains\Quotes\Installation\InstallationCalculator;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a quote: quantity in hundredths, price per unit excl. VAT and amount in cents (ADR 0070). An optional
 * line only counts when it is selected; the note is internal and never reaches the customer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $quote_id
 * @property int $position
 * @property string $line_key
 * @property string $section
 * @property string|null $article_id
 * @property string|null $code
 * @property string $description
 * @property int $quantity_hundredths
 * @property string|null $unit
 * @property int $unit_price_cents
 * @property string $discount_type
 * @property int $discount_bp
 * @property int $discount_cents
 * @property int $amount_cents
 * @property int $vat_rate
 * @property bool $optional
 * @property bool $selected
 * @property string|null $note
 * @property bool $note_checked
 * @property int|null $base_unit_price_cents the price before the share of the travel costs; null = no share
 * @property bool $price_manual typed by hand, so a recalculation leaves it alone
 * @property array{post?: array<string, mixed>|null, calc?: array<string, int>|null, minutes_hundredths?: int|null, time_manual?: bool, prefab?: bool}|null $installation internal, never for the customer
 */
final class QuoteLine extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    public const array COLUMNS = [
        'id', 'quote_id', 'position', 'line_key', 'section', 'article_id', 'code', 'description', 'quantity_hundredths', 'unit',
        'unit_price_cents', 'discount_type', 'discount_bp', 'discount_cents', 'amount_cents', 'vat_rate', 'optional', 'selected', 'note', 'note_checked',
        'base_unit_price_cents', 'price_manual', 'installation',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'quantity_hundredths' => 'integer',
            'unit_price_cents' => 'integer',
            'discount_bp' => 'integer',
            'discount_cents' => 'integer',
            'amount_cents' => 'integer',
            'vat_rate' => 'integer',
            'optional' => 'boolean',
            'selected' => 'boolean',
            'note_checked' => 'boolean',
            'base_unit_price_cents' => 'integer',
            'price_manual' => 'boolean',
            'installation' => 'array',
        ];
    }

    /** The price per unit after the line discount (Melding: TAK-0079). */
    public function netUnitPriceCents(): int
    {
        return LineDiscount::netUnitCents($this->unit_price_cents, $this->discount_type, $this->discount_bp, $this->discount_cents);
    }

    /** Counts in the totals: a regular line, or an option the customer chose. */
    public function counts(): bool
    {
        return ! $this->optional || $this->selected;
    }

    /** The unit price as the editor has it: without the share of the travel costs. */
    public function basePriceCents(): int
    {
        return $this->base_unit_price_cents ?? $this->unit_price_cents;
    }

    /** A line the quote made itself: travel costs, or the labour of loose material lines. */
    public function isOwnLine(): bool
    {
        return in_array($this->line_key, InstallationCalculator::OWN_KEYS, true);
    }
}
