<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Whether a sales order, work order or invoice is Handel or Installatie (ADR 0172). It is not stored on the document: it
 * follows from the quote behind it, and without a quote from the document itself. Work on site is Installatie, the rest Handel.
 */
final class DocumentKind
{
    /** The SQL expression per table; plain text of our own, never user input. */
    private const array SQL = [
        'web_orders' => "coalesce((select q.kind from quotes q where q.tenant_id = web_orders.tenant_id and q.id = web_orders.quote_id), 'handel')",
        'work_orders' => "coalesce((select q.kind from quotes q where q.tenant_id = work_orders.tenant_id and q.id = work_orders.quote_id), 'installatie')",
        // Two lookups that each compare with a plain column: with a subquery as the id, row-level security keeps PostgreSQL off
        // the index and it reads all quotes for every invoice.
        'invoices' => "case when invoices.work_order_id is not null then 'installatie' else coalesce("
            .'(select q.kind from quotes q where q.tenant_id = invoices.tenant_id and q.id = invoices.quote_id), '
            .'(select q.kind from web_orders o join quotes q on q.tenant_id = o.tenant_id and q.id = o.quote_id where invoices.quote_id is null and o.tenant_id = invoices.tenant_id and o.id = invoices.web_order_id), '
            ."'handel') end",
    ];

    /**
     * The expression that gives the kind of a row of this table.
     *
     * @param  key-of<self::SQL>  $table
     * @return literal-string
     */
    public static function sql(string $table): string
    {
        return self::SQL[$table];
    }

    /**
     * Keeps only the rows of one kind; nothing asked keeps all.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  key-of<self::SQL>  $table
     * @return Builder<T>
     */
    public static function filter(Builder $query, string $table, ?string $kind): Builder
    {
        return $kind === null || $kind === '' ? $query : $query->whereRaw(self::SQL[$table].' = ?', [$kind]);
    }

    /**
     * Adds the kind to a list as `sales_kind`.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  key-of<self::SQL>  $table
     * @return Builder<T>
     */
    public static function select(Builder $query, string $table): Builder
    {
        return $query->selectRaw(self::SQL[$table].' as sales_kind');
    }

    /**
     * The kind of one document, for its look (ADR 0175). An unknown id is Handel.
     *
     * @param  key-of<self::SQL>  $table
     */
    public static function find(string $table, string $id): string
    {
        $kind = DB::table($table)->where($table.'.tenant_id', app(Tenancy::class)->id())->where($table.'.id', $id)->selectRaw(self::SQL[$table].' as sales_kind')->value('sales_kind');

        return $kind === Quote::INSTALLATION ? Quote::INSTALLATION : Quote::TRADE;
    }

    /** The kind of an invoice; a credit note follows the invoice it credits. */
    public static function ofInvoice(Invoice $invoice): string
    {
        return $invoice->exists ? self::find('invoices', $invoice->credit_of_id ?? $invoice->id) : Quote::TRADE;
    }

    /**
     * The kind of a row that was read with `select`, for the answer of a list.
     *
     * @return array{sales_kind: string, sales_kind_label: string}
     */
    public static function of(Model $row): array
    {
        $kind = $row->getAttribute('sales_kind') === Quote::INSTALLATION ? Quote::INSTALLATION : Quote::TRADE;

        return ['sales_kind' => $kind, 'sales_kind_label' => Quote::KINDS[$kind]];
    }
}
