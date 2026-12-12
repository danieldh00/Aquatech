<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PriceFactors;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Http\JsonResponse;

/**
 * Builds the detail answer of one article: the relations in a fixed number of queries.
 */
final class ArticleResponse
{
    public function __construct(private readonly PriceFactors $prices, private readonly SupplierDirectory $suppliers) {}

    public function make(Article $article, int $status = 200): JsonResponse
    {
        $article->load([
            'aliases:id,article_id,alias,kind',
            'supplierLinks:id,article_id,supplier_id,supplier_sku,cost_price_cents,order_qty,lead_days,preferred,created_at',
            'packagings:id,article_id,code,name,parent_id,parent_qty,factor,sale_price_cents,business_price_cents,ean,audience,active,sort',
            'subItems:id,group_id,code,name,sub_values,sale_price_cents,archived_at',
            'articleGroup:id,code,name',
        ]);
        $names = $this->suppliers->names(array_values(array_unique($article->supplierLinks->pluck('supplier_id')->filter(is_string(...))->all())));

        return new JsonResponse(ArticleData::detail($article, $this->prices->forArticle($article), $names), $status);
    }
}
