<?php

namespace App\Domains\Dashboard;

use App\Domains\Settings\Modules;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One search box over customers, quotes, work orders, invoices and articles (the old /api/search). Every kind needs the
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
        $add = static function (string $key, string $title, array $items) use (&$groups): void {
            if ($items !== []) {
                $groups[] = ['key' => $key, 'title' => $title, 'items' => $items];
            }
        };

        if ($this->allowed($user, 'klanten', null)) {
            $rows = $this->base('customers')->whereNull('archived_at')->tap(fn ($q) => $this->match($q, $words, ['name', 'company_name', 'email', 'phone']))
                ->orderBy('name')->limit(self::PER_GROUP)->get(['id', 'name', 'company_name', 'email', 'phone']);
            $add('klanten', 'Klanten', $this->items($rows, '/klanten/', static fn (object $row): array => [$row->name, [$row->company_name, $row->email, $row->phone]]));
        }
        if ($this->allowed($user, 'offertes', 'offertes')) {
            $q = $this->base('quotes')->whereNull('deleted_at');
            if (! $user->hasRight('offertes.alle')) {
                $q->where('owner_id', $user->id);
            }
            $this->match($q, $words, ['number', 'title', 'customer_name']);
            $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('updated_at')->limit(self::PER_GROUP)->get(['id', 'number', 'title', 'customer_name', 'status']);
            $add('offertes', 'Offertes', $this->items($rows, '/offertes/', static fn (object $row): array => [$row->number, [$row->title, $row->customer_name, $row->status]]));
        }
        if ($this->allowed($user, 'werkorders', 'werkorders')) {
            $q = $this->base('work_orders')->whereNull('deleted_at');
            $this->match($q, $words, ['number', 'title', 'customer_name', 'address']);
            $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('updated_at')->limit(self::PER_GROUP)->get(['id', 'number', 'title', 'customer_name', 'address']);
            $add('werkorders', 'Werkorders', $this->items($rows, '/werkorders/', static fn (object $row): array => [$row->number, [$row->title, $row->customer_name, $row->address]]));
        }
        if ($this->allowed($user, 'facturen', 'facturen')) {
            $q = $this->base('invoices');
            $this->match($q, $words, ['number', 'customer_name']);
            $rows = $q->orderByRaw('CASE WHEN lower(number) = ? THEN 0 ELSE 1 END', [$query])->orderByDesc('invoice_date')->limit(self::PER_GROUP)->get(['id', 'number', 'customer_name', 'status', 'total_cents']);
            $add('facturen', 'Facturen', $this->items($rows, '/facturen/', static fn (object $row): array => [$row->number ?? 'Concept', [$row->customer_name, $row->status, number_format($row->total_cents / 100, 2, ',', '.')]]));
        }
        if ($this->allowed($user, 'voorraad', 'voorraad')) {
            $q = $this->base('articles')->whereNull('archived_at');
            $this->match($q, $words, ['code', 'name', 'ean']);
            $rows = $q->orderByRaw('CASE WHEN lower(code) = ? THEN 0 ELSE 1 END', [$query])->orderByRaw('lower(name)')->limit(self::PER_GROUP)->get(['id', 'code', 'name']);
            $add('artikelen', 'Artikelen', $this->items($rows, '/artikelen/artikel/', static fn (object $row): array => [trim($row->code.' '.$row->name), []]));
        }

        return ['groups' => $groups];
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
            $query->where(function ($inner) use ($columns, $pattern): void {
                foreach ($columns as $column) {
                    $inner->orWhereRaw("lower({$column}) LIKE ? ESCAPE '\\'", [$pattern]);
                }
            });
        }
    }

    /**
     * @param  iterable<object>  $rows
     * @param  \Closure(object): array{0: string, 1: list<mixed>}  $shape
     * @return list<array{id: string, title: string, subtitle: string, href: string}>
     */
    private function items(iterable $rows, string $prefix, \Closure $shape): array
    {
        $items = [];
        foreach ($rows as $row) {
            [$title, $parts] = $shape($row);
            $items[] = [
                'id' => (string) $row->id,
                'title' => (string) $title,
                'subtitle' => implode(' · ', array_filter(array_map('strval', $parts), static fn (string $part): bool => $part !== '')),
                'href' => $prefix.$row->id,
            ];
        }

        return $items;
    }
}
