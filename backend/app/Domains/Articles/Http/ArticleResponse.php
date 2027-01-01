<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Articles\PriceFactors;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLevel;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Http\JsonResponse;

/**
 * Builds the detail answer of one article: the relations in a fixed number of queries.
 */
final class ArticleResponse
{
    public function __construct(private readonly PriceFactors $prices, private readonly SupplierDirectory $suppliers, private readonly Compositions $compositions, private readonly PhaseOutFacts $phaseOut) {}

    public function make(Article $article, int $status = 200): JsonResponse
    {
        $article->load([
            'aliases:id,article_id,alias,kind,created_by,created_at',
            'aliases.creator:id,name',
            'supplierLinks:id,article_id,supplier_id,supplier_sku,cost_price_cents,order_qty,lead_days,lead_days_min,preferred,supplier_product_name,supplier_note,created_at',
            'supplierLinks.packs:id,article_supplier_id,name,qty,supplier_sku,cost_price_cents,sort',
            'packagings:id,article_id,code,name,parent_id,parent_qty,factor,sale_price_cents,business_price_cents,ean,audience,active,location,sort',
            'subItems:id,group_id,code,name,manufacturer_code,sub_values,sub_sort,sale_price_cents,archived_at,phase_out',
            'articleGroup:id,code,name',
        ]);
        $supplierIds = [];
        foreach ($article->supplierLinks as $link) {
            $supplierIds[(string) $link->supplier_id] = true;
        }
        $names = $this->suppliers->names(array_map(strval(...), array_keys($supplierIds)));

        $parts = $this->compositions->partsOf([$article->id])[$article->id] ?? [];

        return new JsonResponse([
            ...ArticleData::detail($article, $this->prices->forArticle($article), $names, $this->onHand($article), $this->lastFreight($article)),
            // What the user must know before ticking "Uitlopend" (Melding: TAK-0589).
            'phase_out_facts' => $article->is_group ? null : $this->phaseOut->of($article->id),
            // Only here, behind the right for articles: the webshop and customer documents never show the parts (Melding: TAK-0373).
            'composition' => $parts === [] ? null : $this->compositions->overview($parts, $article->composition_fixed_cents),
        ], $status);
    }

    /**
     * Where the inbound transport per unit comes from (TAK-0165): the freight source of the last delivery with freight
     * (geschat = estimate, factuur = actual freight invoice, handmatig) and its date; null when there was none.
     *
     * @return array{source: string, received_at: string}|null
     */
    private function lastFreight(Article $article): ?array
    {
        if ($article->is_group) {
            return null;
        }
        $last = StockLayer::query()->select(['freight_source', 'received_at'])->where('article_id', $article->id)->whereNotNull('freight_cents')
            ->orderByDesc('received_at')->orderByDesc('created_at')->orderByDesc('id')->first();

        return $last === null ? null : ['source' => $last->freight_source, 'received_at' => $last->received_at->toIso8601String()];
    }

    /** Stock on hand in ten-thousandths; null for an article without stock or a group. */
    private function onHand(Article $article): ?int
    {
        if (! $article->stock_managed || $article->is_group) {
            return null;
        }
        $level = StockLevel::query()->where('article_id', $article->id)->value('on_hand');

        return Quantity::fromDatabase($level) ?? 0;
    }
}
