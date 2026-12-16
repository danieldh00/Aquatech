<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShippingClasses\ClassResolver;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * GET|PUT /api/articles/{article}/shipping-class: the shipping class of an article, its quantity switch and the class
 * per packaging (Melding: TAK-0080, ADR 0152), with the class that applies now and where it comes from. Right
 * `voorraad` (like the rest of the article screen).
 */
final class ArticleShippingClassController
{
    public function __construct(private readonly ShippingClasses $classes, private readonly ClassResolver $resolver) {}

    public function show(Article $article): JsonResponse
    {
        return new JsonResponse(['data' => $this->data($article)]);
    }

    public function update(UpdateArticleShippingClassRequest $request, Article $article, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $fields = $request->fields();
        DB::table('articles')->where('tenant_id', $article->tenant_id)->where('id', $article->id)->update($fields);
        $audit->record('articles.shipping_class_updated', $actor->id, [
            'article' => $article->code,
            'class' => $fields['shipping_class_id'] ?? 'volgt',
            'switch_qty' => $fields['shipping_switch_qty'],
            'packagings' => count($request->packagingClasses()),
        ]);

        return new JsonResponse(['data' => $this->data($article)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Article $article): array
    {
        $row = DB::table('articles')->where('tenant_id', $article->tenant_id)->where('id', $article->id)
            ->first(['shipping_class_id', 'shipping_switch_qty', 'shipping_switch_class_id', 'shipping_packaging_classes', 'group_id']);
        /** @var object{shipping_class_id: string|null, shipping_switch_qty: int|string|null, shipping_switch_class_id: string|null, shipping_packaging_classes: string|null, group_id: string|null}|null $row */
        $map = ClassResolver::packagingMap(json_decode(is_string($row?->shipping_packaging_classes) ? $row->shipping_packaging_classes : '{}', true));
        $packagings = DB::table('article_packagings')->where('tenant_id', $article->tenant_id)->where('article_id', $article->id)
            ->orderBy('sort')->get(['code', 'name', 'factor'])
            ->map(static function (object $packaging) use ($map): array {
                /** @var object{code: string, name: string, factor: int|string} $packaging */
                return [
                    'code' => $packaging->code,
                    'name' => $packaging->name,
                    'factor' => (int) $packaging->factor,
                    'shipping_class_id' => $map[$packaging->code] ?? null,
                ];
            })->all();

        return [
            'article_id' => $article->id,
            'is_sub_item' => $row?->group_id !== null,
            'shipping_class_id' => $row?->shipping_class_id,
            'switch_qty' => $row?->shipping_switch_qty === null ? null : (int) $row->shipping_switch_qty,
            'switch_class_id' => $row?->shipping_switch_class_id,
            'packagings' => array_values($packagings),
            'applies' => $this->resolver->sourceOf($article->id),
            'classes' => array_map(static fn (array $class): array => ['id' => $class['id'], 'name' => $class['name'], 'pickup_only' => $class['pickup_only']], $this->classes->rows()),
        ];
    }
}
