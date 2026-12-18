<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShippingClasses\IslandPostcodes;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * GET|PUT /api/webshop/shipping-classes: the shipping classes, the island postcodes and the default class per
 * category (Melding: TAK-0080, ADR 0152). Right `beheer`, module webshop.
 */
final class ShippingClassesController
{
    public function __construct(private readonly ShippingClasses $classes, private readonly IslandPostcodes $islands) {}

    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => $this->data($this->classes->all())]);
    }

    public function update(UpdateShippingClassesRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        [$result, $categories] = DB::transaction(function () use ($request): array {
            $result = $this->classes->replace($request->classes());
            $this->islands->save($request->islands());

            return [$result, $this->classes->setCategoryClasses($request->categoryClasses())];
        });
        $audit->record('webshop.shipping_classes_updated', $actor->id, [
            'classes' => count($result['classes']),
            'deleted' => implode(', ', $result['deleted']),
            'categories' => $categories,
        ]);

        return new JsonResponse(['data' => $this->data($result['classes'])]);
    }

    /**
     * @param  list<array<string, mixed>>  $classes
     * @return array<string, mixed>
     */
    private function data(array $classes): array
    {
        return ['classes' => $classes, 'islands' => $this->islands->ranges(), 'categories' => $this->classes->categories()];
    }
}
