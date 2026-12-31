<?php

namespace App\Domains\Archive;

use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Customer;
use App\Domains\Planner\Plan;
use App\Domains\Quotes\Quote;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The kinds of records the Archief screen can move to the archive and back (ADR 0134): plans, quotes, work orders and
 * customers, and (since TAK-0125) invoices and web orders. Each kind knows its own model, which rows may be archived
 * and how a row is shown in the archive list. Invoices and web orders can be archived and restored but never purged
 * here: invoices have a legal retention period and an order holds the links of invoices and returns.
 */
final class ArchiveKind
{
    public const string PLANS = 'plannen';

    public const string QUOTES = 'offertes';

    public const string WORK_ORDERS = 'werkorders';

    public const string CUSTOMERS = 'klanten';

    public const string INVOICES = 'facturen';

    public const string WEB_ORDERS = 'webshopbestellingen';

    public const array KINDS = [self::PLANS, self::QUOTES, self::WORK_ORDERS, self::CUSTOMERS, self::INVOICES, self::WEB_ORDERS];

    /**
     * Records that point to a record of a kind, as [table, column]. Most of these are `SET NULL`, `CASCADE` or have no foreign
     * key at all, so the database would not refuse: such a record is never removed, the link would be lost silently.
     * ArchiveTest compares this list and OWNED with the foreign keys in the database.
     */
    public const array REFERENCES = [
        self::PLANS => [['quotes', 'plan_id'], ['work_orders', 'plan_id']],
        self::QUOTES => [['web_orders', 'quote_id'], ['invoices', 'quote_id'], ['work_orders', 'quote_id'], ['sales_shipments', 'quote_id']],
        self::WORK_ORDERS => [['service_requests', 'work_order_id'], ['service_requests', 'installation_id'], ['invoices', 'work_order_id'], ['stock_movements', 'work_order_id'], ['stock_reservations', 'work_order_id']],
        self::CUSTOMERS => [['plans', 'customer_id'], ['quotes', 'customer_id'], ['work_orders', 'customer_id'], ['invoices', 'customer_id'], ['web_orders', 'customer_id'], ['service_requests', 'customer_id'], ['debtors', 'customer_id'], ['customer_notes', 'customer_id'], ['inquiries', 'customer_id'], ['customer_price_agreements', 'customer_id'], ['shop_project_lists', 'customer_id'], ['order_drafts', 'customer_id']],
    ];

    /**
     * Tables that are part of the record itself and go with it, per kind. The booked hours, material and photos of a
     * work order are its own registration: whoever removes the work order for good removes those too.
     */
    public const array OWNED = [
        self::PLANS => ['plan_drawing_contacts', 'plan_recognitions'],
        self::QUOTES => ['quote_lines', 'quote_instalments'],
        self::WORK_ORDERS => ['work_order_hours', 'work_order_materials', 'work_order_photos', 'work_order_extras', 'work_order_costings'],
        self::CUSTOMERS => ['season_reminders_sent'],
    ];

    public const array TABLES = [self::PLANS => 'plans', self::QUOTES => 'quotes', self::WORK_ORDERS => 'work_orders', self::CUSTOMERS => 'customers', self::INVOICES => 'invoices', self::WEB_ORDERS => 'web_orders'];

    public const array LABELS = [self::PLANS => 'Plannen', self::QUOTES => 'Offertes', self::WORK_ORDERS => 'Werkorders', self::CUSTOMERS => 'Klanten', self::INVOICES => 'Facturen', self::WEB_ORDERS => 'Webshopbestellingen'];

    /**
     * All rows of a kind that are not deleted, archived or not.
     *
     * @return Builder<covariant Model>
     */
    public static function all(string $kind): Builder
    {
        return match ($kind) {
            self::PLANS => Plan::query()->whereNull('deleted_at'),
            self::QUOTES => Quote::query()->whereNull('deleted_at'),
            self::WORK_ORDERS => WorkOrder::query()->whereNull('deleted_at'),
            self::INVOICES => Invoice::query(),
            self::WEB_ORDERS => WebOrder::query(),
            default => Customer::query(),
        };
    }

    /**
     * The rows that may go to the archive: a quote that is closed, a work order that is done (and has its
     * material booked off) or cancelled, a customer
     * without a login or anonymisation. A plan can always go.
     *
     * @return Builder<covariant Model>
     */
    public static function archivable(string $kind): Builder
    {
        $query = self::all($kind)->whereNull('archived_at');

        return match ($kind) {
            self::QUOTES => $query->whereIn('status', [Quote::ACCEPTED, Quote::REJECTED]),
            self::WORK_ORDERS => WorkOrder::query()->whereNull('deleted_at')->archivable(),
            self::CUSTOMERS => $query->whereNull('user_id')->whereNull('anonymized_at'),
            // An open final invoice stays visible (debtors, reminders, Visma); a new web order still holds stock.
            self::INVOICES => $query->where(static fn (Builder $open) => $open->where('status', '!=', Invoice::FINAL)->orWhereNotNull('credited_at')),
            self::WEB_ORDERS => WebOrder::query()->whereNull('archived_at')->finished(),
            default => $query,
        };
    }

    /**
     * The rows that are finished but may not go to the archive yet, because something still has to be done with them: work orders
     * whose material is not booked off. Null for a kind without such rows.
     *
     * @return Builder<covariant Model>|null
     */
    public static function heldBack(string $kind): ?Builder
    {
        return $kind === self::WORK_ORDERS ? WorkOrder::query()->whereNull('deleted_at')->heldBack() : null;
    }

    /**
     * The archived rows of a kind. A customer that is anonymised stays archived for good.
     *
     * @return Builder<covariant Model>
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
            self::INVOICES => ['number', 'customer_name'],
            self::WEB_ORDERS => ['number', 'name'],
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
            self::INVOICES => [$text('number') === '' ? 'Concept' : $text('number'), $text('customer_name')],
            self::WEB_ORDERS => [$text('number'), $text('name')],
            default => [$text('name'), $text('company_name')],
        };
    }

    /**
     * Rows of a kind that the purge may remove for good: archived ones, and only when no other record points to them (a customer also needs to be without a login).
     *
     * @return Builder<covariant Model>
     */
    public static function purgeable(string $kind): Builder
    {
        if (in_array($kind, [self::INVOICES, self::WEB_ORDERS], true)) {
            return self::archived($kind)->whereRaw('false');
        }
        $query = self::archived($kind);
        $table = self::TABLES[$kind];
        foreach (self::REFERENCES[$kind] as [$other, $column]) {
            $query->whereNotExists(static fn (QueryBuilder $inner) => $inner->from($other)->whereColumn($other.'.'.$column, $table.'.id'));
        }

        return $kind === self::CUSTOMERS ? $query->whereNull('user_id') : $query;
    }
}
