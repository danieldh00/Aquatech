<?php

namespace App\Domains\Planner;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Webshop\StockAvailability;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;

/**
 * What the planner core needs of the organisation (ADR 0075): the own assortment with sale prices (the core only uses
 * articles it knows, so the planner never picks what is not sold) and the own sprinkler library. Same shape as
 * planTenantData in the old application.
 */
final class PlannerData
{
    private const int CACHE_SECONDS = 30;

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly StockAvailability $stock,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * @return array{catalog: array{articles: array<string, array{name: string, price: float, vatRate: float, inStock: bool}>, assortment: list<string>}, library: array{bodies: list<mixed>, nozzles: list<mixed>}|null}
     */
    public function forKernel(): array
    {
        /** @var array{catalog: array{articles: array<string, array{name: string, price: float, vatRate: float, inStock: bool}>, assortment: list<string>}, library: array{bodies: list<mixed>, nozzles: list<mixed>}|null} $data */
        $data = Cache::remember('planner:data:'.$this->tenancy->id(), self::CACHE_SECONDS, fn (): array => [
            'catalog' => $this->catalog(),
            'library' => $this->library(),
        ]);

        return $data;
    }

    /**
     * @return array{articles: array<string, array{name: string, price: float, vatRate: float, inStock: bool}>, assortment: list<string>}
     */
    private function catalog(): array
    {
        $rows = $this->articles->orderable();
        $stock = $this->stock->available(array_map(static fn (array $row): string => $row['id'], $rows));
        $articles = [];
        $codes = [];
        foreach ($rows as $row) {
            $available = $stock[$row['id']] ?? null;
            $articles[$row['code']] = [
                'name' => $row['name'],
                'price' => $row['sale_price_cents'] / 100,
                'vatRate' => (float) $row['vat_rate'],
                'inStock' => ! $row['stock_managed'] || ($available !== null && $available > 0),
            ];
            $codes[] = $row['code'];
        }

        // Codes that look like a number become integer keys in PHP: the list keeps them as text.
        return ['articles' => $articles, 'assortment' => $codes];
    }

    /**
     * Own bodies and nozzles; null when the organisation uses the standard library only.
     *
     * @return array{bodies: list<mixed>, nozzles: list<mixed>}|null
     */
    private function library(): ?array
    {
        $own = ['bodies' => [], 'nozzles' => []];
        foreach (SprinklerEntry::query()->select(['kind', 'data'])->orderBy('kind')->orderBy('key')->get() as $entry) {
            $own[$entry->kind === 'body' ? 'bodies' : 'nozzles'][] = $entry->data;
        }

        return $own['bodies'] === [] && $own['nozzles'] === [] ? null : $own;
    }
}
