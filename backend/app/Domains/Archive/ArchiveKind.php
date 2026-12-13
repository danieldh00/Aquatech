<?php

namespace App\Domains\Archive;

use App\Domains\Klanten\Customer;
use App\Domains\Planner\Plan;
use App\Domains\Quotes\Quote;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The kinds of records the Archief screen can move to the archive and back (ADR 0134): plans, quotes, work orders and
 * customers. Each kind knows its own model, which rows may be archived and how a row is shown in the archive list.
 * Invoices and web orders have no archive column in the new schema and are not part of it.
 */
final class ArchiveKind
{
    public const string PLANS = 'plannen';

    public const string QUOTES = 'offertes';

    public const string WORK_ORDERS = 'werkorders';

    public const string CUSTOMERS = 'klanten';

    public const array KINDS = [self::PLANS, self::QUOTES, self::WORK_ORDERS, self::CUSTOMERS];

    /** Tables that point to a customer with `ON DELETE SET NULL`: a customer with any of these is never removed, the link would be lost. */
    private const array CUSTOMER_REFERENCES = ['plans', 'quotes', 'work_orders', 'invoices', 'web_orders', 'service_requests', 'debtors'];

    public const array LABELS = [self::PLANS => 'Plannen', self::QUOTES => 'Offertes', self::WORK_ORDERS => 'Werkorders', self::CUSTOMERS => 'Klanten'];

    /**
     * All rows of a kind that are not deleted, archived or not.
     *
     * @return Builder<Model>
     */
    public static function all(string $kind): Builder
    {
        return match ($kind) {
            self::PLANS => Plan::query()->whereNull('deleted_at'),
            self::QUOTES => Quote::query()->whereNull('deleted_at'),
            self::WORK_ORDERS => WorkOrder::query()->whereNull('deleted_at'),
            default => Customer::query(),
        };
    }

    /**
     * The rows that may go to the archive: a quote that is closed, a work order that is done or cancelled, a customer
     * without a login or anonymisation. A plan can always go.
     *
     * @return Builder<Model>
     */
    public static function archivable(string $kind): Builder
    {
        $query = self::all($kind)->whereNull('archived_at');

        return match ($kind) {
            self::QUOTES => $query->whereIn('status', [Quote::ACCEPTED, Quote::REJECTED]),
            self::WORK_ORDERS => $query->whereIn('status', [WorkOrder::DONE, WorkOrder::CANCELLED]),
            self::CUSTOMERS => $query->whereNull('user_id')->whereNull('anonymized_at'),
            default => $query,
        };
    }

    /**
     * The archived rows of a kind. A customer that is anonymised stays archived for good.
     *
     * @return Builder<Model>
     */
    public static function archived(string $kind): Builder
    {
        $query = self::all($kind)->whereNotNull('archived_at');

        return $kind === self::CUSTOMERS ? $query->whereNull('anonymized_at') : $query;
    }

    /**
     * The columns the search text looks in.
     *
     * @return list<string>
     */
    public static function searchColumns(string $kind): array
    {
        return match ($kind) {
            self::PLANS => ['title', 'customer_name'],
            self::QUOTES, self::WORK_ORDERS => ['number', 'title', 'customer_name'],
            default => ['name', 'company_name'],
        };
    }

    /**
     * The title and the second line of a row in the archive list.
     *
     * @return array{string, string}
     */
    public static function describe(string $kind, Model $row): array
    {
        $text = static fn (string $column): string => is_string($row->getAttribute($column)) ? (string) $row->getAttribute($column) : '';

        return match ($kind) {
            self::PLANS => [$text('title'), $text('customer_name')],
            self::QUOTES, self::WORK_ORDERS => [trim($text('number').' '.$text('title')), $text('customer_name')],
            default => [$text('name'), $text('company_name')],
        };
    }

    /**
     * Rows of a kind that the purge may remove for good: archived ones, a customer only without a login or any record that points to them.
     *
     * @return Builder<Model>
     */
    public static function purgeable(string $kind): Builder
    {
        $query = self::archived($kind);

        if ($kind !== self::CUSTOMERS) {
            return $query;
        }
        $query->whereNull('user_id');
        foreach (self::CUSTOMER_REFERENCES as $table) {
            $query->whereNotExists(static fn ($inner) => $inner->from($table)->whereColumn($table.'.customer_id', 'customers.id'));
        }

        return $query;
    }
}
