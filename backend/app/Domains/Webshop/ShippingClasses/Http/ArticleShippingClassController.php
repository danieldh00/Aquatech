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
 * per packaging (Melding: TAK-0080, ADR 0152), with the class that applies now and why. Per unit (base unit and each
 * packaging) also the weight, measures and girth the automatic class uses (TAK-0153). Right `voorraad` (like the rest
 * of the article screen).
 */
final class ArticleShippingClassController
{
    /** A packaging whose class is chosen automatically (the default). */
    public const string AUTO = 'auto';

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
            'class' => $fields['shipping_class_id'] ?? ($fields['shipping_class_auto'] ? 'automatisch' : 'volgt'),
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
            ->first(['shipping_class_id', 'shipping_class_auto', 'shipping_switch_qty', 'shipping_switch_class_id', 'shipping_packaging_classes', 'group_id']);
        /** @var object{shipping_class_id: string|null, shipping_class_auto: bool|int|string, shipping_switch_qty: int|string|null, shipping_switch_class_id: string|null, shipping_packaging_classes: string|null, group_id: string|null}|null $row */
        $map = ClassResolver::packagingMap(json_decode(is_string($row?->shipping_packaging_classes) ? $row->shipping_packaging_classes : '{}', true));
        $packagings = [];
        foreach (DB::table('article_packagings')->where('tenant_id', $article->tenant_id)->where('article_id', $article->id)->orderBy('sort')->get(['code', 'name', 'factor']) as $packaging) {
            /** @var object{code: string, name: string, factor: int|string} $packaging */
            $chosen = $map[$packaging->code] ?? self::AUTO;
            $packagings[] = [
                'code' => $packaging->code,
                'name' => $packaging->name,
                'factor' => (int) $packaging->factor,
                // A class id, 'auto' (the default) or null (follows the article).
                'shipping_class_id' => $chosen === ClassResolver::PACKAGING_FOLLOWS ? null : $chosen,
            ];
        }
        $classes = $this->classes->rows();
        $units = $this->resolver->unitsOf($article->id, array_column($packagings, 'code'), $classes);
        $empty = ['unit' => null, 'girth_mm' => null, 'applies' => ['class_id' => null, 'source' => ClassResolver::FROM_NONE, 'source_name' => null, 'reason' => '', 'flagged' => false]];
        $unitRows = [self::unitRow(null, $units[''] ?? $empty)];
        foreach ($packagings as $packaging) {
            $unitRows[] = self::unitRow($packaging['code'], $units[$packaging['code']] ?? $empty);
        }
        $auto = $row !== null && in_array($row->shipping_class_auto, [true, 1, '1', 't', 'true'], true);

        return [
            'article_id' => $article->id,
            'is_sub_item' => $row?->group_id !== null,
            'shipping_class_id' => $row?->shipping_class_id,
            'auto' => $row?->shipping_class_id === null && $auto,
            'switch_qty' => $row?->shipping_switch_qty === null ? null : (int) $row->shipping_switch_qty,
            'switch_class_id' => $row?->shipping_switch_class_id,
            'packagings' => $packagings,
            'applies' => ($units[''] ?? $empty)['applies'],
            'units' => $unitRows,
            'classes' => array_map(static fn (array $class): array => ['id' => $class['id'], 'name' => $class['name'], 'pickup_only' => $class['pickup_only']], $classes),
        ];
    }

    /**
     * One row of the unit table: the data (mm and grams, null when unknown), the girth and the class that applies.
     *
     * @param  array{unit: array{shape: string, length_mm: int|null, width_mm: int|null, height_mm: int|null, outer_diameter_mm: int|null, weight_grams: int|null}|null, girth_mm: int|null, applies: array{class_id: string|null, source: string, source_name: string|null, reason: string, flagged: bool}}  $unit
     * @return array<string, mixed>
     */
    private static function unitRow(?string $code, array $unit): array
    {
        $data = $unit['unit'];

        return [
            'code' => $code,
            'shape' => $data['shape'] ?? null,
            'length_mm' => $data['length_mm'] ?? null,
            'width_mm' => $data['width_mm'] ?? null,
            'height_mm' => $data['height_mm'] ?? null,
            'outer_diameter_mm' => $data['outer_diameter_mm'] ?? null,
            'weight_grams' => $data['weight_grams'] ?? null,
            'girth_mm' => $unit['girth_mm'],
            'applies' => $unit['applies'],
        ];
    }
}
