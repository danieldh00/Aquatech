<?php

namespace App\Domains\Backups;

use App\Domains\Invoices\Payments\InvoicePayment;
use App\Domains\Quotes\Quote;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a full restore left behind (Melding: TAK-0539): servertaak 0009 keeps the data from before the restore for seven days
 * in schema `hub_voor_herstel_<stamp>`. This compares it with the live data and lists what exists only there: orders,
 * online payments, final invoices, accepted quotes and stock bookings that have to be done again, and customers that were
 * erased under the AVG after the backup and are back with their data. Read only.
 *
 * @phpstan-type Row array{id: string, label: string, detail: string, amount_cents: int|null, at: string}
 * @phpstan-type Kind array{key: string, title: string, advice: string, count: int, rows: list<Row>}
 */
final class RestoreLoss
{
    /** The Excel file and the screen show at most this many lines per kind; the count is always complete. */
    public const int MAX_ROWS = 5000;

    public function __construct(private readonly BackupHost $host, private readonly Tenancy $tenancy) {}

    /**
     * Null when there is nothing to compare: no successful restore, or the previous data is already cleaned up.
     *
     * @return array{restored_at: string, backup: string, kinds: list<Kind>}|null
     */
    public function report(int $limit = self::MAX_ROWS): ?array
    {
        $restore = $this->host->restore();
        $schema = $restore['previous_schema'] ?? '';
        if ($restore === null || $restore['state'] !== 'geslaagd' || $schema === '' || ! $this->exists($schema)) {
            return null;
        }

        return [
            'restored_at' => $restore['finished_at'],
            'backup' => $restore['backup'],
            'kinds' => [
                $this->kind('bestellingen', 'Bestellingen', 'Neem contact op met de klant en voer de bestelling opnieuw in.', $limit,
                    $this->onlyThere($schema, 'web_orders'), 'old.number', 'old.name', 'old.total_incl_cents', 'old.created_at'),
                $this->kind('betalingen-bestellingen', 'Online betalingen van bestellingen', 'Zoek de betaling op in Mollie en koppel of betaal terug.', $limit,
                    $this->paidThere($schema, 'web_order_payments', 'paid'), 'old.provider_id', "''", 'old.amount_cents', 'old.created_at'),
                $this->kind('betalingen-facturen', 'Online betalingen van facturen', 'Zoek de betaling op in Mollie en zet de factuur op betaald.', $limit,
                    $this->paidThere($schema, 'invoice_payments', InvoicePayment::PAID), 'old.provider_id', "''", 'old.amount_cents', 'old.created_at'),
                $this->kind('facturen', 'Definitieve facturen', 'De klant heeft deze factuur mogelijk al. Maak hem opnieuw en let op het nummer.', $limit,
                    $this->finalInvoices($schema), 'old.number', 'old.customer_name', 'old.total_cents', 'old.created_at'),
                $this->kind('offertes', 'Geaccepteerde offertes', 'De klant gaf akkoord. Zet de offerte opnieuw op geaccepteerd.', $limit,
                    $this->acceptedQuotes($schema), 'old.number', 'old.customer_name', 'old.total_cents', 'old.responded_at'),
                $this->kind('voorraad', 'Voorraadboekingen', 'Boek de mutatie opnieuw of tel het artikel.', $limit,
                    $this->onlyThere($schema, 'stock_movements')->leftJoin("{$schema}.articles as article", 'article.id', '=', 'old.article_id'),
                    "coalesce(article.code, '')", "old.kind || ' ' || trim_scale(old.quantity::numeric)", null, 'old.created_at'),
                $this->kind('gewiste-klanten', 'Gewiste klanten die terug zijn', 'Wis deze klant opnieuw (AVG): open de klant en kies Klant wissen.', $limit,
                    $this->erasedCustomers($schema), 'live.name', "''", null, 'old.anonymized_at'),
            ],
        ];
    }

    /** Rows of a table that exist only in the previous data. */
    private function onlyThere(string $schema, string $table): Builder
    {
        return $this->there($schema, $table)->whereNotExists(static fn (Builder $live) => $live->from($table, 'live')->whereColumn('live.id', 'old.id'));
    }

    /**
     * Payments that were paid there and are missing or not paid here (the payment link existed already at the backup).
     * An order keeps the word of Mollie (`paid`), an invoice its own.
     */
    private function paidThere(string $schema, string $table, string $paid): Builder
    {
        return $this->there($schema, $table)->where('old.status', $paid)
            ->whereNotExists(static fn (Builder $live) => $live->from($table, 'live')->whereColumn('live.id', 'old.id')->where('live.status', $paid));
    }

    /** Invoices that were final there and are missing or still a draft here. */
    private function finalInvoices(string $schema): Builder
    {
        return $this->there($schema, 'invoices')->where('old.status', '<>', 'concept')
            ->whereNotExists(static fn (Builder $live) => $live->from('invoices', 'live')->whereColumn('live.id', 'old.id')->where('live.status', '<>', 'concept'));
    }

    private function acceptedQuotes(string $schema): Builder
    {
        return $this->there($schema, 'quotes')->where('old.status', Quote::ACCEPTED)
            ->whereNotExists(static fn (Builder $live) => $live->from('quotes', 'live')->whereColumn('live.id', 'old.id')->where('live.status', Quote::ACCEPTED));
    }

    private function erasedCustomers(string $schema): Builder
    {
        return $this->there($schema, 'customers')->whereNotNull('old.anonymized_at')
            ->join('customers as live', 'live.id', '=', 'old.id')->whereNull('live.anonymized_at');
    }

    private function there(string $schema, string $table): Builder
    {
        return DB::table("{$schema}.{$table}", 'old')->where('old.tenant_id', $this->tenancy->id());
    }

    /**
     * The expressions are constants of this class, never input.
     *
     * @param  literal-string  $label
     * @param  literal-string  $detail
     * @param  literal-string|null  $amount
     * @param  literal-string  $at
     * @return Kind
     */
    private function kind(string $key, string $title, string $advice, int $limit, Builder $query, string $label, string $detail, ?string $amount, string $at): array
    {
        $rows = [];
        $found = (clone $query)->select('old.id')
            ->selectRaw("{$label} as label")->selectRaw("{$detail} as detail")->selectRaw(($amount ?? 'null::bigint').' as amount_cents')->selectRaw("{$at} as moment")
            ->orderByRaw($at)->orderBy('old.id')->limit($limit)->get();
        foreach ($found as $row) {
            $rows[] = [
                'id' => self::text($row->id), 'label' => self::text($row->label), 'detail' => self::text($row->detail),
                'amount_cents' => is_numeric($row->amount_cents) ? (int) $row->amount_cents : null, 'at' => is_string($row->moment) ? CarbonImmutable::parse($row->moment)->toIso8601String() : '',
            ];
        }

        return ['key' => $key, 'title' => $title, 'advice' => $advice, 'count' => $query->count(), 'rows' => $rows];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function exists(string $schema): bool
    {
        return (bool) DB::scalar('select exists (select 1 from pg_namespace where nspname = ?)', [$schema]);
    }
}
