<?php

namespace App\Domains\Mcp;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\OpenAmount;
use App\Domains\Klanten\Customer;
use App\Domains\Mcp\Tools\ToolInput;
use App\Domains\Quotes\Quote;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read functions of the AI connection across domains (port of hub/backend/src/mcp/mcp-lookups.js): customers, open
 * invoices per debtor, the status of an invoice or webshop order on number. Read-only, explicit columns, no query per
 * row; which kind someone may ask for is decided by the tools with the rights of the role (ADR 0065).
 */
final class McpLookups
{
    /** How many invoices come along per debtor shown (the totals always count everything). */
    private const int INVOICES_PER_DEBTOR = 10;

    /** Per debtor: on customer, otherwise on debtor, otherwise on name (a loose invoice without customer). */
    private const string GROUP_KEY = "(CASE WHEN customer_id IS NOT NULL THEN 'k:' || customer_id::text WHEN debtor_id IS NOT NULL THEN 'd:' || debtor_id::text ELSE 'n:' || lower(customer_name) END)";

    private const array CUSTOMER_COLUMNS = ['id', 'name', 'company_name', 'email', 'phone', 'address', 'customer_group', 'kvk_number', 'vat_number', 'wholesale', 'wholesale_discount_bp', 'payment_days', 'document_language', 'archived_at'];

    private const array INVOICE_COLUMNS = ['id', 'number', 'status', 'kind', 'customer_name', 'invoice_date', 'due_date', 'total_cents', 'paid_at'];

    private const array SEARCHED = ['name', 'company_name', 'email', 'phone', 'address'];

    /**
     * Active customers with every search word in name, company, e-mail, phone or address.
     *
     * @return list<Customer>
     */
    public function searchCustomers(string $search, int $limit, ?User $user): array
    {
        $columns = SensitiveData::searchable(self::SEARCHED, $user);
        $query = Customer::query()->select(self::CUSTOMER_COLUMNS)->whereNull('archived_at')->whereNull('anonymized_at');
        foreach (array_slice(preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8) as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(static function ($match) use ($pattern, $columns): void {
                foreach ($columns as $column) {
                    $match->orWhereLike($column, $pattern);
                }
            });
        }

        return array_values($query->orderByRaw('lower(name)')->orderBy('id')->limit($limit)->get()->all());
    }

    /** A customer (also archived, never anonymised), or null; a value that is no uuid never reaches the database. */
    public function customer(string $id): ?Customer
    {
        if (preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $id) !== 1) {
            return null;
        }

        return Customer::query()->select(self::CUSTOMER_COLUMNS)->whereKey($id)->whereNull('anonymized_at')->first();
    }

    /**
     * The open invoices (final, not paid) per debtor, largest amount first. The database adds up per debtor; only of
     * the debtors shown the invoices themselves come along.
     *
     * @return array<string, mixed>
     */
    public function openInvoices(bool $onlyLate, int $limit): array
    {
        $today = self::today();
        $groups = [];
        $rows = self::stillOpen()
            ->selectRaw(self::GROUP_KEY.' AS group_key, MAX(customer_id::text) AS customer_id, MAX(customer_name) AS customer_name, COUNT(*) AS invoice_count, '
                .'SUM('.OpenAmount::SQL.') AS open_total, SUM('.OpenAmount::SQL.') FILTER (WHERE due_date < ?) AS late_total, MIN(due_date) AS oldest_due', [$today])
            ->groupByRaw(self::GROUP_KEY)->get();
        foreach ($rows as $row) {
            $open = self::num($row->open_total);
            if ($open === 0) {
                continue;
            }
            $groups[] = [
                'key' => self::str($row->group_key), 'naam' => self::str($row->customer_name), 'klantId' => is_string($row->customer_id) ? $row->customer_id : null,
                'openstaand' => ToolInput::euros($open), 'teLaat' => ToolInput::euros(self::num($row->late_total)), 'open_cents' => $open, 'late_cents' => self::num($row->late_total),
                'aantalFacturen' => self::num($row->invoice_count), 'oudsteVervaldatum' => self::day($row->oldest_due),
            ];
        }
        $late = array_values(array_filter($groups, static fn (array $group): bool => $group['late_cents'] > 0));
        $chosen = $onlyLate ? $late : $groups;
        usort($chosen, static fn (array $left, array $right): int => [$right['open_cents'], $left['naam']] <=> [$left['open_cents'], $right['naam']]);
        $shown = array_slice($chosen, 0, $limit);

        $invoices = [];
        if ($shown !== []) {
            $keys = array_map(static fn (array $group): string => $group['key'], $shown);
            $ranked = self::stillOpen()
                ->selectRaw(self::GROUP_KEY.' AS group_key, number, status, kind, customer_name, invoice_date, due_date, total_cents, '.OpenAmount::SQL.' AS open_cents, '
                    .'ROW_NUMBER() OVER (PARTITION BY '.self::GROUP_KEY.' ORDER BY invoice_date, id) AS position')
                ->whereRaw(self::GROUP_KEY.' IN ('.implode(', ', array_fill(0, count($keys), '?')).')', $keys);
            $rows = DB::query()->fromSub($ranked, 'ranked')->where('position', '<=', self::INVOICES_PER_DEBTOR)->orderBy('group_key')->orderBy('position')->get();
            foreach ($rows as $row) {
                $invoices[self::str($row->group_key)][] = self::invoiceView($row, $today);
            }
        }

        $total = array_sum(array_map(static fn (array $group): int => $group['open_cents'], $groups));
        $lateTotal = array_sum(array_map(static fn (array $group): int => $group['late_cents'], $groups));

        return [
            'debiteuren' => array_map(static function (array $group) use ($invoices): array {
                $list = $invoices[$group['key']] ?? [];
                unset($group['key'], $group['open_cents'], $group['late_cents']);

                return [...$group, 'facturen' => $list, 'facturenGetoond' => count($list)];
            }, $shown),
            'aantalGetoond' => count($shown), 'aantalGevonden' => count($chosen),
            'aantalDebiteuren' => count($groups), 'aantalTeLaat' => count($late),
            'totaalOpenstaand' => ToolInput::euros($total), 'totaalTeLaat' => ToolInput::euros($lateTotal),
        ];
    }

    /**
     * Every invoice that still has something to pay as a row (for the Excel report), by customer and date.
     *
     * @return array{rows: list<array<string, mixed>>, truncated: bool}
     */
    public function openInvoiceRows(int $limit): array
    {
        $today = self::today();
        $rows = self::stillOpen()->select(self::INVOICE_COLUMNS)->selectRaw(OpenAmount::SQL.' AS open_cents')
            ->orderBy('customer_name')->orderBy('invoice_date')->orderBy('id')->limit($limit + 1)->get();
        $views = [];
        foreach ($rows->take($limit) as $row) {
            $views[] = self::invoiceView($row, $today);
        }

        return ['rows' => $views, 'truncated' => $rows->count() > $limit];
    }

    /**
     * What a customer still has to pay (final, unpaid invoices); the ten oldest come along as example.
     *
     * @return array<string, mixed>
     */
    public function customerBalance(string $customerId): array
    {
        $today = self::today();
        $sums = self::stillOpen()->where('customer_id', $customerId)
            ->selectRaw('COUNT(*) AS invoice_count, SUM('.OpenAmount::SQL.') AS open_total, SUM('.OpenAmount::SQL.') FILTER (WHERE due_date < ?) AS late_total', [$today])
            ->first();
        $rows = self::stillOpen()->select(self::INVOICE_COLUMNS)->selectRaw(OpenAmount::SQL.' AS open_cents')->where('customer_id', $customerId)
            ->orderBy('invoice_date')->orderBy('id')->limit(10)->get();

        return [
            'openstaand' => ToolInput::euros(self::num($sums->open_total ?? 0)), 'teLaat' => ToolInput::euros(self::num($sums->late_total ?? 0)),
            'aantalFacturen' => self::num($sums->invoice_count ?? 0), 'facturen' => $rows->map(static fn (\stdClass $row): array => self::invoiceView($row, $today))->values()->all(),
        ];
    }

    /**
     * The status of an invoice on number, with its id for the link.
     *
     * @return array<string, mixed>|null
     */
    public function invoiceStatus(string $number): ?array
    {
        $row = Invoice::query()->toBase()->select(self::INVOICE_COLUMNS)->selectRaw(OpenAmount::SQL.' AS open_cents')->whereIn('number', self::numberCandidates($number))->first();
        if ($row === null) {
            return null;
        }

        return ['id' => self::str($row->id), ...self::invoiceView($row, self::today()), 'status' => self::str($row->status), 'betaaldOp' => self::moment($row->paid_at)];
    }

    /**
     * The status of a webshop order on number, with its id for the link.
     *
     * @return array<string, mixed>|null
     */
    public function orderStatus(string $number): ?array
    {
        $row = WebOrder::query()->toBase()->select(['id', 'number', 'status', 'name', 'total_incl_cents', 'payment_method', 'pay_status', 'source', 'bank_transfer', 'created_at'])
            ->whereIn('number', self::numberCandidates($number))->first();

        return $row === null ? null : ['id' => self::str($row->id), ...self::orderView($row)];
    }

    /**
     * Webshop orders with one status (default the open ones), oldest first.
     *
     * @return array<string, mixed>
     */
    public function orderList(string $status, int $limit): array
    {
        $base = WebOrder::query()->toBase()->where('status', $status);
        $found = (clone $base)->count();
        $rows = $base->select(['id', 'number', 'status', 'name', 'total_incl_cents', 'payment_method', 'pay_status', 'source', 'bank_transfer', 'created_at'])
            ->orderBy('created_at')->orderBy('id')->limit($limit)->get();

        return [
            'status' => $status, 'aantalGevonden' => $found, 'aantalGetoond' => $rows->count(),
            'bestellingen' => $rows->map(static fn (\stdClass $row): array => self::orderView($row))->values()->all(),
        ];
    }

    /**
     * A webshop order row as the AI sees it.
     *
     * @return array<string, mixed>
     */
    private static function orderView(\stdClass $row): array
    {
        $view = [
            'nummer' => self::str($row->number), 'status' => self::str($row->status), 'klant' => self::str($row->name),
            'totaalInclBtw' => ToolInput::euros(self::num($row->total_incl_cents)), 'besteldOp' => self::moment($row->created_at),
            'betaling' => $row->payment_method !== WebOrder::ONLINE ? 'op rekening' : ($row->source === WebOrder::SOURCE_SHOP && ! $row->bank_transfer ? 'online' : 'vooraf betalen'),
        ];
        if (is_string($row->pay_status) && $row->pay_status !== '') {
            $view['betaalstatus'] = $row->pay_status;
        }

        return $view;
    }

    /** The invoices that still have something to pay, by the rule of OpenAmount. */
    private static function stillOpen(): Builder
    {
        return Invoice::query()->toBase()->where('status', Invoice::FINAL)->whereRaw(OpenAmount::SQL.' <> 0');
    }

    /**
     * An invoice row as the AI sees it.
     *
     * @return array<string, mixed>
     */
    private static function invoiceView(\stdClass $row, string $today): array
    {
        $due = self::day($row->due_date);

        return [
            'nummer' => self::str($row->number), 'soort' => $row->kind === Invoice::CREDIT ? 'creditnota' : 'factuur',
            'klant' => self::str($row->customer_name), 'datum' => self::day($row->invoice_date), 'vervaldatum' => $due,
            'bedragInclBtw' => ToolInput::euros(self::num($row->total_cents)),
            'openstaand' => ToolInput::euros(self::num($row->open_cents)),
            'dagenTeLaat' => self::num($row->open_cents) !== 0 && $due !== null && $due < $today
                ? (int) CarbonImmutable::parse($due)->diffInDays(CarbonImmutable::parse($today)) : 0,
        ];
    }

    /** A database value as text ('' for null). */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** A database value as whole number (sums come back as text from PostgreSQL). */
    private static function num(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * A document number as given and in capitals (numbers like F2026-0001 are in capitals).
     *
     * @return list<string>
     */
    private static function numberCandidates(string $number): array
    {
        $clean = ToolInput::text($number, 40);

        return $clean === '' ? ['-'] : array_values(array_unique([$clean, mb_strtoupper($clean)]));
    }

    /**
     * The status of a work order on number, with its id for the link (right `werkorders`, checked by the tool).
     *
     * @return array<string, mixed>|null
     */
    public function workOrderStatus(string $number): ?array
    {
        $row = WorkOrder::query()->toBase()->select(['id', 'number', 'status', 'title', 'customer_name', 'planned_date', 'quote_number'])
            ->whereIn('number', self::numberCandidates($number))->whereNull('deleted_at')->first();

        return $row === null ? null : [
            'id' => self::str($row->id), 'nummer' => self::str($row->number), 'status' => self::str($row->status), 'titel' => self::str($row->title),
            'klant' => self::str($row->customer_name), 'geplandOp' => self::day($row->planned_date), 'offerte' => $row->quote_number === null ? null : self::str($row->quote_number),
        ];
    }

    /**
     * The five most recent work orders of a customer.
     *
     * @return list<array{nummer: string, status: string, titel: string, geplandOp: string|null}>
     */
    public function recentWorkOrders(string $customerId): array
    {
        $rows = WorkOrder::query()->toBase()->select(['number', 'status', 'title', 'planned_date'])
            ->where('customer_id', $customerId)->whereNull('deleted_at')
            ->orderByDesc('created_at')->orderByDesc('number')->limit(5)->get();

        return array_values(array_map(static fn (\stdClass $row): array => [
            'nummer' => self::str($row->number), 'status' => self::str($row->status), 'titel' => self::str($row->title), 'geplandOp' => self::day($row->planned_date),
        ], $rows->all()));
    }

    /**
     * The status of a quote on number, with its id for the link. Without the right `offertes.alle` only the user's own quotes.
     *
     * @return array<string, mixed>|null
     */
    public function quoteStatus(string $number, User $user): ?array
    {
        $query = Quote::query()->toBase()->select(['id', 'number', 'status', 'title', 'customer_name', 'quote_date', 'total_cents'])
            ->whereIn('number', self::numberCandidates($number))->whereNull('deleted_at');
        if (! $user->hasRight('offertes.alle')) {
            $query->where('owner_id', $user->id);
        }
        $row = $query->first();

        return $row === null ? null : [
            'id' => self::str($row->id), 'nummer' => self::str($row->number), 'status' => self::str($row->status), 'titel' => self::str($row->title),
            'klant' => self::str($row->customer_name), 'datum' => self::day($row->quote_date), 'totaalInclBtw' => self::num($row->total_cents) / 100,
        ];
    }

    /**
     * The five most recent quotes of a customer (own quotes only without the right `offertes.alle`).
     *
     * @return list<array{nummer: string, status: string, titel: string, totaalInclBtw: float}>
     */
    public function recentQuotes(string $customerId, User $user): array
    {
        $query = Quote::query()->toBase()->select(['number', 'status', 'title', 'total_cents'])
            ->where('customer_id', $customerId)->whereNull('deleted_at');
        if (! $user->hasRight('offertes.alle')) {
            $query->where('owner_id', $user->id);
        }
        $rows = $query->orderByDesc('created_at')->orderByDesc('number')->limit(5)->get();

        return array_values(array_map(static fn (\stdClass $row): array => [
            'nummer' => self::str($row->number), 'status' => self::str($row->status), 'titel' => self::str($row->title), 'totaalInclBtw' => self::num($row->total_cents) / 100,
        ], $rows->all()));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Europe/Amsterdam')->toDateString();
    }

    private static function day(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }

    private static function moment(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->toIso8601String() : null;
    }
}
