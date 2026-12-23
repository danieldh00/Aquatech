<?php

namespace App\Domains\Quotes\Instalments;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One payment moment of a quote (ADR 0176): a part of the total, when it is asked and what happens around it. Internal:
 * never in anything the customer sees of the quote.
 *
 * @phpstan-import-type Event from PaymentSchedules
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $quote_id
 * @property int $position
 * @property int $pct_bp
 * @property string $moment
 * @property string $moment_name
 * @property CarbonImmutable|null $due_on
 * @property string|null $description
 * @property list<Event> $events
 * @property string|null $invoice_id
 * @property CarbonImmutable|null $reached_at
 * @property CarbonImmutable|null $noticed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class QuoteInstalment extends Model
{
    use BelongsToTenant, HasUuids;

    public const array COLUMNS = ['id', 'quote_id', 'position', 'pct_bp', 'moment', 'moment_name', 'due_on', 'description', 'events', 'invoice_id', 'reached_at', 'noticed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer', 'pct_bp' => 'integer', 'due_on' => 'immutable_date', 'events' => 'array', 'reached_at' => 'immutable_datetime',
            'noticed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    /** The days of an event of this instalment; null when it does not have the event. */
    public function daysOf(string $type): ?int
    {
        foreach ($this->events as $event) {
            if ($event['type'] === $type) {
                return $event['days'];
            }
        }

        return null;
    }

    /**
     * The instalments of a quote in order.
     *
     * @return list<self>
     */
    public static function ofQuote(string $quoteId): array
    {
        return array_values(self::query()->select(self::COLUMNS)->where('quote_id', $quoteId)->orderBy('position')->get()->all());
    }
}
