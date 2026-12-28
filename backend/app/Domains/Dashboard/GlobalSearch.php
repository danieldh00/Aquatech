<?php

namespace App\Domains\Dashboard;

use App\Domains\Settings\Modules;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One search box over customers, quotes, sales orders, work orders, invoices, articles, purchase orders, inbound
 * shipments and suppliers (the old /api/search; the last four kinds and orders: Melding: TAK-0545). Every kind needs the
 * right and the module of its own screen; each group is capped, filtered on the organisation and returns only a short
 * line per hit (title, subtitle, SPA path), never the whole record.
 */
final class GlobalSearch
{
    private const int MIN_LENGTH = 2;

    private const int MAX_LENGTH = 80;

    private const int MAX_WORDS = 5;

    private const int PER_GROUP = 5;

    public function __construct(private readonly Tenancy $tenancy, private readonly Modules $modules) {}

    /**
     * @return list<string> The lower-case words of the text (at most five).
     */
    public static function wordsOf(string $text): array
    {
        $words = preg_split('/\s+/', mb_strtolower(mb_substr(trim($text), 0, self::MAX_LENGTH))) ?: [];

        return array_slice(array_values(array_filter($words, static fn (string $word): bool => $word !== '')), 0, self::MAX_WORDS);
    }

    /**
     * @return array{groups: list<array{key: string, title: string, items: list<array{id: string, title: string, subtitle: string, href: string}>}>}
     */
    public function search(User $user, string $text): array
    {
        $words = self::wordsOf($text);
        $query = implode(' ', $words);
        if (mb_strlen($query) < self::MIN_LENGTH) {
            return ['groups' => []];
        }
        $groups = [];

        if ($this->allowed($user, 'klanten.inzien', null)) {
            // Without the right on contact details they are not shown and not searched either (a hit would confirm them).
            $contact = SensitiveData::hides(SensitiveData::CONTACT, $user) ? [] : ['email', 'phone'];
            $rows = $this->base('customers')->whereNull('archived_at')->tap(fn ($q) => $this->match($q, $words, ['name', 'company_name', ...$contact]))
                ->orderBy('name')->limit(self::PER_GROUP)->get(['id', 'name', 'company_name', ...$contact]);
            $this->push($groups, 'klanten', 'Klanten', $this->items($rows, '/klanten/', static fn (object $row): array => [Cells::text($row, 'name'), [Cells::text($row, 'company_name'), Cells::text($row, 'email'), Cells::text($row, 'phone')]]));
        }
        if ($this->allowed($user, 'offertes.inzien', 'offertes')) {
            $q = $this->base('quotes')->whereNull('deleted_at');
            if (! $user->hasRight('offertes.alle')) {
                $q->where('owner_id', $user->id);
            }
            $this->match($q, $words, ['number', 'title', 'customer_name']);
            $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('updated_at')->limit(self::PER_GROUP)->get(['id', 'number', 'title', 'customer_name', 'status']);
            $this->push($groups, 'offertes', 'Offertes', $this->items($rows, '/offertes/', static fn (object $row): array => [Cells::text($row, 'number'), [Cells::text($row, 'title'), Cells::text($row, 'customer_name'), Cells::text($row, 'status')]]));
        }
        if ($this->allowed($user, 'verkooporders.inzien', 'webshop')) {
            $q = $this->base('web_orders');
            $this->match($q, $words, ['number', 'name']);
            $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('created_at')->limit(self::PER_GROUP)->get(['id', 'number', 'name', 'status']);
            $this->push($groups, 'bestellingen', 'Bestellingen', $this->items($rows, '/bestellingen/', static fn (object $row): array => [Cells::text($row, 'number'), [Cells::text($row, 'name'), WebOrder::STATUS_LABELS[Cells::text($row, 'status')] ?? '']]));
        }
        if ($this->allowed($user, 'werkorders.inzien', 'werkorders')) {
            $q = $this->base('work_orders')->whereNull('deleted_at');
            $this->match($q, $words, ['number', 'title', 'customer_name', 'address']);
            $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('updated_at')->limit(self::PER_GROUP)->get(['id', 'number', 'title', 'customer_name', 'address']);
            $this->push($groups, 'werkorders', 'Werkorders', $this->items($rows, '/werkorders/', static fn (object $row): array => [Cells::text($row, 'number'), [Cells::text($row, 'title'), Cells::text($row, 'customer_name'), Cells::text($row, 'address')]]));
        }
        if ($this->allowed($user, 'facturen.inzien', 'facturen')) {
            $q = $this->base('invoices');
            $this->match($q, $words, ['number', 'customer_name']);
            $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('invoice_date')->limit(self::PER_GROUP)->get(['id', 'number', 'customer_name', 'status', 'total_cents']);
            $amounts = ! SensitiveData::hides(SensitiveData::PROJECT, $user);
            $this->push($groups, 'facturen', 'Facturen', $this->items($rows, '/facturen/', static fn (object $row): array => [Cells::text($row, 'number') !== '' ? Cells::text($row, 'number') : 'Concept', [Cells::text($row, 'customer_name'), Cells::text($row, 'status'), $amounts ? number_format(Cells::int($row, 'total_cents') / 100, 2, ',', '.') : '']]));
        }
        if ($this->allowed($user, 'artikelen.inzien', 'voorraad')) {
            $q = $this->base('articles')->whereNull('archived_at');
            $this->match($q, $words, ['code', 'name', 'ean']);
            $rows = $q->orderByRaw('CASE WHEN lower(code) = ? THEN 0 ELSE 1 END', [$query])->orderByRaw('lower(name)')->limit(self::PER_GROUP)->get(['id', 'code', 'name']);
            $this->push($groups, 'artikelen', 'Artikelen', $this->items($rows, '/artikelen/artikel/', static fn (object $row): array => [trim(Cells::text($row, 'code').' '.Cells::text($row, 'name')), []]));
        }
        if ($this->allowed($user, 'inkoop.inzien', 'voorraad')) {
            array_push($groups, ...$this->purchasing($words, $query));
        }

        return ['groups' => $groups];
    }

    /**
     * Purchase orders, inbound shipments and suppliers; the caller checks the right and the module.
     *
     * @param  list<string>  $words
     * @return list<array{key: string, title: string, items: list<array{id: string, title: string, subtitle: string, href: string}>}>
     */
    private function purchasing(array $words, string $query): array
    {
        $groups = [];
        $q = $this->base('purchase_orders');
        $this->match($q, $words, ['number', 'supplier_reference']);
        $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('created_at')->limit(self::PER_GROUP)->get(['id', 'number', 'supplier_reference', 'supplier_id']);
        $names = $this->base('suppliers')->whereIn('id', $rows->pluck('supplier_id')->all())->pluck('name', 'id')->all();
        $this->push($groups, 'inkooporders', 'Inkooporders', $this->items($rows, '/inkooporders/', static function (object $row) use ($names): array {
            $supplier = $names[Cells::text($row, 'supplier_id')] ?? '';

            return [Cells::text($row, 'number'), [is_string($supplier) ? $supplier : '', Cells::text($row, 'supplier_reference')]];
        }));

        $q = $this->base('shipments');
        $this->match($q, $words, ['number', 'container_number', 'bill_of_lading']);
        $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('created_at')->limit(self::PER_GROUP)->get(['id', 'number', 'container_number', 'bill_of_lading']);
        $this->push($groups, 'zendingen', 'Zendingen', $this->items($rows, '/zendingen/', static fn (object $row): array => [Cells::text($row, 'number'), [Cells::text($row, 'container_number'), Cells::text($row, 'bill_of_lading')]]));

        $q = $this->base('suppliers')->whereNull('archived_at');
        $this->match($q, $words, ['name', 'code']);
        $rows = $q->orderByRaw('CASE WHEN lower(code) = ? THEN 0 ELSE 1 END', [$query])->orderByRaw('lower(name)')->limit(self::PER_GROUP)->get(['id', 'name', 'code']);
        $items = $this->items($rows, '', static fn (object $row): array => [Cells::text($row, 'name'), [Cells::text($row, 'code')]]);
        // A supplier has no screen of its own: the hit opens the list with only that name.
        $items = array_map(static fn (array $item): array => [...$item, 'href' => '/leveranciers?zoek='.rawurlencode($item['title'])], $items);
        $this->push($groups, 'leveranciers', 'Leveranciers', $items);

        return $groups;
    }

    /**
     * Adds a group when it has at least one hit.
     *
     * @param  list<array{key: string, title: string, items: list<array{id: string, title: string, subtitle: string, href: string}>}>  $groups
     * @param  list<array{id: string, title: string, subtitle: string, href: string}>  $items
     */
    private function push(array &$groups, string $key, string $title, array $items): void
    {
        if ($items !== []) {
            $groups[] = ['key' => $key, 'title' => $title, 'items' => $items];
        }
    }

    /** The user needs the right and the module of that screen must be on. */
    private function allowed(User $user, string $right, ?string $module): bool
    {
        return $user->hasRight($right) && ($module === null || $this->modules->isOn($module));
    }

    private function base(string $table): Builder
    {
        return DB::table($table)->where('tenant_id', $this->tenancy->id());
    }

    /**
     * Every word must appear (case-insensitive) in at least one of the columns; % and _ in the input are literal.
     *
     * @param  list<string>  $words
     * @param  list<string>  $columns  Fixed names from this class, never input.
     */
    private function match(Builder $query, array $words, array $columns): void
    {
        foreach ($words as $word) {
            $pattern = '%'.addcslashes($word, '\\%_').'%';
            $query->where(function (Builder $inner) use ($columns, $pattern): void {
                foreach ($columns as $column) {
                    // The column names are fixed in this class (never input), so the interpolation is safe.
                    $inner->orWhereRaw("lower({$column}) LIKE ? ESCAPE '\\'", [$pattern]); // @phpstan-ignore argument.type
                }
            });
        }
    }

    /**
     * @param  iterable<object>  $rows
     * @param  \Closure(object): array{0: string, 1: array<int, string>}  $shape
     * @return list<array{id: string, title: string, subtitle: string, href: string}>
     */
    private function items(iterable $rows, string $prefix, \Closure $shape): array
    {
        $items = [];
        foreach ($rows as $row) {
            [$title, $parts] = $shape($row);
            $items[] = [
                'id' => Cells::text($row, 'id'),
                'title' => $title,
                'subtitle' => implode(' · ', array_filter($parts, static fn (string $part): bool => $part !== '')),
                'href' => $prefix.Cells::text($row, 'id'),
            ];
        }

        return $items;
    }
}
