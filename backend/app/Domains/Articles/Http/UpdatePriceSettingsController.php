<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PriceSettings;
use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\SupplierDirectory;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Saves the price settings. Sale prices that follow the factor do not change by themselves: the new prices show as
 * proposals in "Prijzen na te kijken" (TAK-0165), so `repriced` is 0. Only with the right `beheer`.
 * 409 `changed` when somebody else changed them after the page loaded.
 */
final class UpdatePriceSettingsController
{
    public function __invoke(UpdatePriceSettingsRequest $request, SupplierDirectory $suppliers, PriceFactors $prices, AuditLog $audit, Tenancy $tenancy): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $categories = $request->factors('categories');
        $supplierFactors = $request->factors('suppliers');

        // Settings and the sale prices that follow them change together, or not at all.
        $repriced = DB::transaction(function () use ($request, $categories, $supplierFactors, $suppliers, $prices, $actor, $tenancy): int {
            // One save at a time: a second one waits here and then sees the new factors.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['article-price-settings:'.$tenancy->id()]);
            if ($request->filled('version') && $request->string('version')->toString() !== PriceSettingsData::make($suppliers)['version']) {
                throw new HttpResponseException(new JsonResponse(['message' => ArticleText::get('price_settings_changed'), 'code' => 'changed'], 409));
            }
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

            return $prices->reprice($actor->id, 'factorinstelling');
        });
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
