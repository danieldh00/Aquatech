<?php

namespace App\Domains\Quotes;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The states of a quote that are not a status but follow from its dates and from what was made of it (Melding: TAK-0541).
 * One place, so the filter of the list and the open tasks of the dashboard always select the same quotes.
 */
final class QuoteStates
{
    /** Sent and past its last valid day. */
    public const string EXPIRED = 'verlopen';

    /** Sent and valid for at most a week more. */
    public const string EXPIRING = 'verloopt';

    /** Accepted, and no order, work order or invoice was made of it. */
    public const string UNSTARTED = 'opvolgen';

    public const array ALL = [self::EXPIRED, self::EXPIRING, self::UNSTARTED];

    private const int EXPIRING_DAYS = 7;

    /** Narrows a query on `quotes` to one of these states. */
    public static function only(Builder $query, string $state): Builder
    {
        $today = CarbonImmutable::now('Europe/Amsterdam')->startOfDay();

        return match ($state) {
            self::EXPIRED => $query->where('quotes.status', Quote::SENT)->where('quotes.valid_until', '<', $today->toDateString()),
            self::EXPIRING => $query->where('quotes.status', Quote::SENT)->whereBetween('quotes.valid_until', [$today->toDateString(), $today->addDays(self::EXPIRING_DAYS)->toDateString()]),
            default => self::unstarted($query),
        };
    }

    /**
     * Expired quotes whose customer asked for a new one after the last valid day. A request of before a longer validity
     * no longer counts (the same rule as Quote::renewalRequested()).
     */
    public static function renewalRequested(Builder $query): Builder
    {
        return self::only($query, self::EXPIRED)->whereRaw("(quotes.renewal_requested_at AT TIME ZONE 'Europe/Amsterdam')::date > quotes.valid_until");
    }

    /**
     * A cancelled order, a deleted or cancelled work order and a credited invoice do not count. Neither does an invoice for
     * a deposit or an instalment: those are made at the acceptance, before anyone did anything.
     */
    private static function unstarted(Builder $query): Builder
    {
        return $query->where('quotes.status', Quote::ACCEPTED)
            ->whereNotExists(fn (Builder $order): Builder => self::of($order, 'web_orders')->where('made.status', '<>', 'geannuleerd'))
            ->whereNotExists(fn (Builder $work): Builder => self::of($work, 'work_orders')->where('made.status', '<>', 'geannuleerd')->whereNull('made.deleted_at'))
            ->whereNotExists(fn (Builder $invoice): Builder => self::of($invoice, 'invoices')->where('made.kind', 'factuur')->whereNull('made.deposit')->whereNull('made.credited_at'));
    }

    private static function of(Builder $query, string $table): Builder
    {
        return $query->selectRaw('1')->from($table.' as made')->whereColumn('made.quote_id', 'quotes.id')->whereColumn('made.tenant_id', 'quotes.tenant_id');
    }
}
