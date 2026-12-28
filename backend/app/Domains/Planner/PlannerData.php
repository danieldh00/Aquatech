<?php

namespace App\Domains\Planner;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\StockAvailability;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;

/**
 * What the planner core needs of the organisation (ADR 0075): the own articles with sale prices, by the code the core
 * knows (so the planner never picks what is not sold), and the own sprinkler library. An article that got another code is
 * found by its old one, and its id goes along, so a quote from the plan links the right article (Melding: TAK-0526).
 *
 * @phpstan-type PlannerArticle array{id: string, code: string, name: string, price: float, vatRate: float, inStock: bool}
 * @phpstan-type PlannerCatalog array{articles: array<string, PlannerArticle>, assortment: list<string>, unknownCodes: int}
 */
final class PlannerData
{
    /** The number goes up when the content changes: the cache survives an update. */
    public const string CACHE_KEY = 'planner:data:2:';

    private const int CACHE_SECONDS = 30;

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly StockAvailability $stock,
        private readonly Tenancy $tenancy,
        private readonly ShopPricer $pricer,
    ) {}

    /**
     * @return array{catalog: PlannerCatalog, library: array{bodies: list<mixed>, nozzles: list<mixed>}|null}
     */
    public function forKernel(): array
    {
        /** @var array{catalog: PlannerCatalog, library: array{bodies: list<mixed>, nozzles: list<mixed>}|null} $data */
        $data = Cache::remember(self::CACHE_KEY.$this->tenancy->id(), self::CACHE_SECONDS, function (): array {
            $library = $this->library();

            return ['catalog' => $this->catalog(self::codes($library)), 'library' => $library];
        });

        return $data;
    }

    /**
     * The articles for a visitor: only what is published in the webshop, without ids.
     *
     * @return array{articles: array<string, array{code: string, name: string, price: float, vatRate: float, inStock: bool}>, assortment: list<string>}
     */
    public function forVisitors(): array
    {
        $catalog = $this->forKernel()['catalog'];
        $published = [];
        foreach ($this->pricer->published($this->articles->orderable(ids: array_column($catalog['articles'], 'id'))) as $row) {
            $published[$row['article']['id']] = true;
        }
        $articles = [];
        foreach ($catalog['articles'] as $code => $article) {
            if (isset($published[$article['id']])) {
                unset($article['id']);
                $articles[$code] = $article;
            }
        }

        return ['articles' => $articles, 'assortment' => array_map(strval(...), array_keys($articles))];
    }

    /**
     * @param  list<string>  $codes  the codes the core knows, in capitals
     * @return PlannerCatalog
     */
    private function catalog(array $codes): array
    {
        $rows = array_column($this->articles->orderable(), null, 'id');
        $found = array_filter($this->articles->byCodes($codes), static fn (array $article): bool => isset($rows[$article['id']]));
        $ids = array_values(array_unique(array_column($found, 'id')));
        $stock = $this->stock->available($ids);
        $articles = [];
        foreach ($found as $code => ['id' => $id]) {
            $row = $rows[$id];
            $available = $stock[$id] ?? null;
            $articles[$code] = [
                'id' => $id,
                'code' => $row['code'],
                'name' => $row['name'],
                'price' => $row['sale_price_cents'] / 100,
                'vatRate' => (float) $row['vat_rate'],
                'inStock' => ! $row['stock_managed'] || ($available !== null && $available > 0),
            ];
        }

        // Codes that look like a number become integer keys in PHP: the list keeps them as text.
        return ['articles' => $articles, 'assortment' => array_map(strval(...), array_keys($articles)), 'unknownCodes' => count($rows) - count($ids)];
    }

    /**
     * The codes the core can use: those of its standard catalogue (a test of the core keeps codes.json the same) and those
     * of the own bodies and nozzles.
     *
     * @param  array{bodies: list<mixed>, nozzles: list<mixed>}|null  $library
     * @return list<string>
     */
    private static function codes(?array $library): array
    {
        $codes = array_filter((array) json_decode((string) file_get_contents(resource_path('planner/codes.json')), true), is_string(...));
        foreach ([...($library['bodies'] ?? []), ...($library['nozzles'] ?? [])] as $part) {
            $code = is_array($part) ? ($part['code'] ?? null) : null;
            if (is_string($code) && trim($code) !== '') {
                $codes[] = mb_strtoupper(trim($code));
            }
        }

        return array_values(array_unique($codes));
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
