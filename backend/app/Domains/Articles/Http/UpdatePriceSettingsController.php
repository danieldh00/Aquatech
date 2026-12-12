<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Category;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PriceSettings;
use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\SupplierDirectory;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Saves the price settings and puts the sale prices that follow the factor right at once (each change in the audit
 * log). Only with the right `beheer`.
 */
final class UpdatePriceSettingsController
{
    public function __invoke(UpdatePriceSettingsRequest $request, SupplierDirectory $suppliers, PriceFactors $prices, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $categories = $request->factors('categories');
        $supplierFactors = $request->factors('suppliers');

        DB::transaction(function () use ($request, $categories, $supplierFactors, $suppliers): void {
            PriceSettings::current()->fill([
                'default_factor' => $request->defaultFactor(),
                'rounding_mode' => $request->string('rounding_mode')->toString(),
                'rounding_direction' => $request->string('rounding_direction')->toString(),
            ])->save();
            Category::query()->whereNotNull('price_factor')->whereNotIn('id', array_keys($categories))->update(['price_factor' => null]);
            foreach ($categories as $id => $factor) {
                Category::query()->whereKey($id)->update(['price_factor' => $factor]);
            }
            $suppliers->setFactors($supplierFactors);
        });

        $repriced = $prices->reprice($actor->id, 'factorinstelling');
        $audit->record('articles.price_settings_updated', $actor->id, [
            'default' => $request->defaultFactor(),
            'rounding' => $request->string('rounding_mode')->toString(),
            'categories' => count($categories),
            'suppliers' => count($supplierFactors),
            'repriced' => $repriced,
        ]);

        return new JsonResponse(PriceSettingsData::make($suppliers, $repriced));
    }
}
