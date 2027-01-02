<?php

use App\Domains\Articles\Composition\Http\PreviewCompositionController;
use App\Domains\Articles\Http\ApplyBulkPricesController;
use App\Domains\Articles\Http\ApplyCodeConversionController;
use App\Domains\Articles\Http\ApplySizeConversionController;
use App\Domains\Articles\Http\ArchiveArticleController;
use App\Domains\Articles\Http\BulkArticlesController;
use App\Domains\Articles\Http\BulkSupplierController;
use App\Domains\Articles\Http\CatalogueController;
use App\Domains\Articles\Http\ChangeArticleCodeController;
use App\Domains\Articles\Http\CheckSubItemRowsController;
use App\Domains\Articles\Http\CodeProposalController;
use App\Domains\Articles\Http\CopySubItemController;
use App\Domains\Articles\Http\DecideSpecDraftsController;
use App\Domains\Articles\Http\DeleteArticleController;
use App\Domains\Articles\Http\DeleteBrandController;
use App\Domains\Articles\Http\DeleteCategoryController;
use App\Domains\Articles\Http\DeleteKindController;
use App\Domains\Articles\Http\DeleteUnitController;
use App\Domains\Articles\Http\DutchSpecsController;
use App\Domains\Articles\Http\ExportArticlesController;
use App\Domains\Articles\Http\ExportChoicesController;
use App\Domains\Articles\Http\ExportPriceOverviewController;
use App\Domains\Articles\Http\ImportArticlesController;
use App\Domains\Articles\Http\ImportNewArticlesController;
use App\Domains\Articles\Http\ImportTemplateController;
use App\Domains\Articles\Http\LinkSubItemsController;
use App\Domains\Articles\Http\ListArticleIdsController;
use App\Domains\Articles\Http\ListArticlesController;
use App\Domains\Articles\Http\ListCodeConversionController;
use App\Domains\Articles\Http\ListSizeConversionController;
use App\Domains\Articles\Http\LookupSpecsController;
use App\Domains\Articles\Http\MergeArticlesController;
use App\Domains\Articles\Http\MergeCategoriesController;
use App\Domains\Articles\Http\MergeGroupsController;
use App\Domains\Articles\Http\NewImportTemplateController;
use App\Domains\Articles\Http\PreviewBulkPricesController;
use App\Domains\Articles\Http\PreviewCategoryMergeController;
use App\Domains\Articles\Http\PriceOverviewController;
use App\Domains\Articles\Http\PriceProposalsController;
use App\Domains\Articles\Http\RegroupSubItemController;
use App\Domains\Articles\Http\RenameArticleController;
use App\Domains\Articles\Http\ReorderSubItemsController;
use App\Domains\Articles\Http\RestoreArticleController;
use App\Domains\Articles\Http\SaveSubItemRowsController;
use App\Domains\Articles\Http\SetSubValueController;
use App\Domains\Articles\Http\ShowArticleController;
use App\Domains\Articles\Http\ShowArticleDeliveryController;
use App\Domains\Articles\Http\ShowArticleShippingController;
use App\Domains\Articles\Http\ShowPriceSettingsController;
use App\Domains\Articles\Http\ShowRelatedController;
use App\Domains\Articles\Http\ShowRelatedLookupRunController;
use App\Domains\Articles\Http\ShowSpecLookupRunController;
use App\Domains\Articles\Http\StartRelatedLookupRunController;
use App\Domains\Articles\Http\StartSpecLookupRunController;
use App\Domains\Articles\Http\StopRelatedLookupRunController;
use App\Domains\Articles\Http\StopSpecLookupRunController;
use App\Domains\Articles\Http\StoreArticleController;
use App\Domains\Articles\Http\StoreBrandController;
use App\Domains\Articles\Http\StoreCategoryController;
use App\Domains\Articles\Http\StoreKindController;
use App\Domains\Articles\Http\StoreSubItemController;
use App\Domains\Articles\Http\StoreUnitController;
use App\Domains\Articles\Http\SuggestMergesController;
use App\Domains\Articles\Http\UpdateAliasesController;
use App\Domains\Articles\Http\UpdateArticleController;
use App\Domains\Articles\Http\UpdateArticleDeliveryController;
use App\Domains\Articles\Http\UpdateArticleShippingController;
use App\Domains\Articles\Http\UpdateArticleSuppliersController;
use App\Domains\Articles\Http\UpdateBrandController;
use App\Domains\Articles\Http\UpdateCategoryController;
use App\Domains\Articles\Http\UpdateKindController;
use App\Domains\Articles\Http\UpdatePackagingsController;
use App\Domains\Articles\Http\UpdatePriceSettingsController;
use App\Domains\Articles\Http\UpdateRelatedController;
use App\Domains\Articles\Labels\Http\PrintLabelsController;
use App\Domains\Articles\Labels\Http\ShowLabelTemplatesController;
use App\Domains\Articles\Labels\Http\UpdateLabelTemplatesController;
use App\Domains\Articles\Media\Http\BulkImageController;
use App\Domains\Articles\Media\Http\DeleteDocumentController;
use App\Domains\Articles\Media\Http\DeleteImageController;
use App\Domains\Articles\Media\Http\ListThumbsPendingController;
use App\Domains\Articles\Media\Http\OrderImagesController;
use App\Domains\Articles\Media\Http\ReadDocumentSpecsController;
use App\Domains\Articles\Media\Http\ShowDocumentController;
use App\Domains\Articles\Media\Http\ShowImageController;
use App\Domains\Articles\Media\Http\ShowMediaController;
use App\Domains\Articles\Media\Http\StoreDocumentController;
use App\Domains\Articles\Media\Http\StoreImageController;
use App\Domains\Articles\Media\Http\StoreThumbController;
use App\Domains\Articles\Media\Http\UpdateDocumentController;
use App\Domains\Articles\PumpCurves\Http\ReadPumpCurvesController;
use App\Domains\Articles\PumpCurves\Http\ShowPumpCurvesController;
use App\Domains\Articles\PumpCurves\Http\UpdatePumpCurvesController;
use App\Domains\Articles\SeriesVariants\Http\AddSeriesVariantController;
use App\Domains\Articles\SeriesVariants\Http\DeleteUnstockedVariantController;
use App\Domains\Articles\SeriesVariants\Http\ReadSeriesVariantsController;
use App\Domains\Articles\SeriesVariants\Http\ShowSeriesVariantsController;
use App\Domains\Articles\SeriesVariants\Http\StoreUnstockedVariantController;
use App\Domains\Articles\Specifications\Http\DeleteSpecAttributeController;
use App\Domains\Articles\Specifications\Http\ExportSpecsController;
use App\Domains\Articles\Specifications\Http\ImportSpecsController;
use App\Domains\Articles\Specifications\Http\ListSpecAttributesController;
use App\Domains\Articles\Specifications\Http\ShowArticleSpecsController;
use App\Domains\Articles\Specifications\Http\ShowCategorySpecsController;
use App\Domains\Articles\Specifications\Http\StoreSpecAttributeController;
use App\Domains\Articles\Specifications\Http\UpdateArticleSpecsController;
use App\Domains\Articles\Specifications\Http\UpdateCategorySpecsController;
use App\Domains\Articles\Specifications\Http\UpdateSpecAttributeController;
use Illuminate\Support\Facades\Route;

/*
 * Articles: the catalogue with groups and sub-articles, speaking codes, old numbers, suppliers, packagings,
 * categories, brands, kinds, units and the price factor (ADR 0023). Everything needs the right `voorraad`, as in the
 * old application; changing the price settings needs `beheer`.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:artikelen'])->prefix('articles')->group(function (): void {
    Route::get('/', ListArticlesController::class)->name('articles.index');
    Route::get('/ids', ListArticleIdsController::class)->name('articles.ids');
    Route::post('/composition/preview', PreviewCompositionController::class)->name('articles.composition.preview');
    Route::post('/bulk', BulkArticlesController::class)->middleware('right:artikelen.volledig')->name('articles.bulk');
    Route::post('/bulk-image', BulkImageController::class)->middleware('throttle:30,1,articles-bulk-image')->middleware('right:artikelen.volledig')->name('articles.bulk-image');
    Route::post('/bulk-supplier', BulkSupplierController::class)->middleware(['right:artikelen.volledig', 'right:gegevens.inkoopprijzen'])->name('articles.bulk-supplier');
    Route::post('/bulk-prices/preview', PreviewBulkPricesController::class)->middleware(['right:artikelen.prijzen', 'right:gegevens.inkoopprijzen'])->name('articles.bulk-prices.preview');
    Route::post('/bulk-prices', ApplyBulkPricesController::class)->middleware('throttle:10,1,articles-bulk-prices')->middleware(['right:artikelen.prijzen', 'right:gegevens.inkoopprijzen'])->name('articles.bulk-prices.apply');
    Route::post('/', StoreArticleController::class)->name('articles.store');
    Route::get('/catalogue', CatalogueController::class)->name('articles.catalogue');
    Route::get('/merge-suggestions', SuggestMergesController::class)->name('articles.merge-suggestions');
    Route::post('/merge', MergeArticlesController::class)->middleware('throttle:20,1,articles-merge')->middleware('right:artikelen.volledig')->name('articles.merge');
    Route::post('/merge-groups', MergeGroupsController::class)->middleware('throttle:20,1,articles-merge-groups')->middleware('right:artikelen.volledig')->name('articles.merge-groups');
    Route::get('/code-proposal', CodeProposalController::class)->name('articles.code-proposal');
    Route::get('/code-conversion', ListCodeConversionController::class)->name('articles.code-conversion');
    Route::post('/code-conversion', ApplyCodeConversionController::class)->middleware('throttle:10,1,articles-code-conversion')->middleware('right:artikelen.volledig')->name('articles.code-conversion.apply');
    Route::get('/size-conversion', ListSizeConversionController::class)->name('articles.size-conversion');
    Route::post('/size-conversion', ApplySizeConversionController::class)->middleware('throttle:10,1,articles-size-conversion')->middleware('right:artikelen.volledig')->name('articles.size-conversion.apply');

    Route::get('/spec-lookup-run', ShowSpecLookupRunController::class)->name('articles.spec-lookup-run.show');
    Route::post('/spec-lookup-run', StartSpecLookupRunController::class)->middleware('throttle:6,60,articles-spec-lookup-run')->middleware('right:artikelen.volledig')->name('articles.spec-lookup-run.start');
    Route::post('/spec-lookup-run/stop', StopSpecLookupRunController::class)->name('articles.spec-lookup-run.stop');

    Route::get('/{article}', ShowArticleController::class)->whereUuid('article')->name('articles.show');
    Route::put('/{article}', UpdateArticleController::class)->whereUuid('article')->name('articles.update');
    Route::delete('/{article}', DeleteArticleController::class)->whereUuid('article')->middleware('right:artikelen.volledig')->name('articles.destroy');
    Route::post('/{article}/archive', ArchiveArticleController::class)->whereUuid('article')->name('articles.archive');
    Route::post('/{article}/restore', RestoreArticleController::class)->whereUuid('article')->name('articles.restore');
    Route::post('/{article}/sub-items', StoreSubItemController::class)->whereUuid('article')->name('articles.sub-items.store');
    Route::post('/{article}/copy', CopySubItemController::class)->whereUuid('article')->name('articles.copy');
    Route::put('/{article}/sub-value', SetSubValueController::class)->whereUuid('article')->name('articles.sub-value');
    Route::put('/{article}/name', RenameArticleController::class)->whereUuid('article')->name('articles.name');
    Route::post('/{article}/sub-items/check', CheckSubItemRowsController::class)->whereUuid('article')->name('articles.sub-items.check');
    Route::put('/{article}/sub-items', SaveSubItemRowsController::class)->whereUuid('article')->middleware('throttle:30,1,articles-sub-item-rows')->name('articles.sub-items.save');
    Route::put('/{article}/sub-items/order', ReorderSubItemsController::class)->whereUuid('article')->name('articles.sub-items.order');
    Route::post('/{article}/link-items', LinkSubItemsController::class)->whereUuid('article')->middleware('throttle:20,1,articles-link-items')->name('articles.link-items');
    Route::post('/{article}/regroup', RegroupSubItemController::class)->whereUuid('article')->name('articles.regroup');
    Route::post('/{article}/specs/lookup', LookupSpecsController::class)->middleware('throttle:20,1,articles-specs-lookup')->whereUuid('article')->name('articles.specs.lookup');
    Route::post('/{article}/specs/dutch', DutchSpecsController::class)->middleware('throttle:20,1,articles-specs-dutch')->whereUuid('article')->name('articles.specs.dutch');
    Route::post('/{article}/specs/drafts', DecideSpecDraftsController::class)->whereUuid('article')->name('articles.specs.drafts');
    Route::post('/{article}/change-code', ChangeArticleCodeController::class)->whereUuid('article')->middleware('throttle:20,1,articles-change-code')->middleware('right:artikelen.volledig')->name('articles.change-code');
    Route::put('/{article}/aliases', UpdateAliasesController::class)->whereUuid('article')->name('articles.aliases.update');
    Route::put('/{article}/suppliers', UpdateArticleSuppliersController::class)->whereUuid('article')->middleware('right:gegevens.inkoopprijzen')->name('articles.suppliers.update');
    Route::put('/{article}/packagings', UpdatePackagingsController::class)->whereUuid('article')->name('articles.packagings.update');
    Route::get('/{article}/delivery', ShowArticleDeliveryController::class)->whereUuid('article')->name('articles.delivery.show');
    Route::put('/{article}/delivery', UpdateArticleDeliveryController::class)->whereUuid('article')->name('articles.delivery.update');
    Route::get('/spec-attributes', ListSpecAttributesController::class)->name('articles.spec-attributes.index');
    Route::get('/categories/{category}/specs', ShowCategorySpecsController::class)->whereUuid('category')->name('articles.categories.specs.show');
    Route::get('/{article}/specs', ShowArticleSpecsController::class)->whereUuid('article')->name('articles.specs.show');
    Route::put('/{article}/specs', UpdateArticleSpecsController::class)->whereUuid('article')->name('articles.specs.update');
    Route::get('/{article}/documents/variants', ShowSeriesVariantsController::class)->whereUuid('article')->name('articles.documents.variants.show');
    Route::post('/{article}/series-variants', AddSeriesVariantController::class)->whereUuid('article')->name('articles.series-variants.store');
    Route::post('/{article}/unstocked-variants', StoreUnstockedVariantController::class)->whereUuid('article')->name('articles.unstocked-variants.store');
    Route::delete('/{article}/unstocked-variants/{variant}', DeleteUnstockedVariantController::class)->whereUuid(['article', 'variant'])->name('articles.unstocked-variants.destroy');
    Route::get('/{article}/pump-curves', ShowPumpCurvesController::class)->whereUuid('article')->name('articles.pump-curves.show');
    Route::put('/{article}/pump-curves', UpdatePumpCurvesController::class)->whereUuid('article')->name('articles.pump-curves.update');
    Route::get('/{article}/shipping', ShowArticleShippingController::class)->whereUuid('article')->name('articles.shipping.show');
    Route::put('/{article}/shipping', UpdateArticleShippingController::class)->whereUuid('article')->name('articles.shipping.update');

    Route::get('/image-thumbs', ListThumbsPendingController::class)->name('articles.image-thumbs');
    Route::get('/{article}/media', ShowMediaController::class)->whereUuid('article')->name('articles.media.show');
    Route::get('/{article}/image', ShowImageController::class)->whereUuid('article')->name('articles.image.show');
    Route::get('/{article}/documents/{document}', ShowDocumentController::class)->whereUuid(['article', 'document'])->name('articles.documents.show');
    Route::put('/{article}/images/order', OrderImagesController::class)->whereUuid('article')->name('articles.images.order');
    Route::delete('/{article}/images/{image}', DeleteImageController::class)->whereUuid(['article', 'image'])->name('articles.images.destroy');
    Route::delete('/{article}/documents/{document}', DeleteDocumentController::class)->whereUuid(['article', 'document'])->name('articles.documents.destroy');
    Route::patch('/{article}/documents/{document}', UpdateDocumentController::class)->whereUuid(['article', 'document'])->name('articles.documents.update');

    Route::post('/categories', StoreCategoryController::class)->name('articles.categories.store');
    Route::put('/categories/{category}', UpdateCategoryController::class)->whereUuid('category')->name('articles.categories.update');
    Route::delete('/categories/{category}', DeleteCategoryController::class)->whereUuid('category')->middleware('right:artikelen.volledig')->name('articles.categories.destroy');

    Route::post('/brands', StoreBrandController::class)->name('articles.brands.store');
    Route::put('/brands/{brand}', UpdateBrandController::class)->whereUuid('brand')->name('articles.brands.update');
    Route::delete('/brands/{brand}', DeleteBrandController::class)->whereUuid('brand')->middleware('right:artikelen.volledig')->name('articles.brands.destroy');

    Route::post('/kinds', StoreKindController::class)->name('articles.kinds.store');
    Route::put('/kinds/{kind}', UpdateKindController::class)->whereUuid('kind')->name('articles.kinds.update');
    Route::delete('/kinds/{kind}', DeleteKindController::class)->whereUuid('kind')->middleware('right:artikelen.volledig')->name('articles.kinds.destroy');

    Route::post('/units', StoreUnitController::class)->name('articles.units.store');
    Route::delete('/units/{unit}', DeleteUnitController::class)->whereUuid('unit')->middleware('right:artikelen.volledig')->name('articles.units.destroy');

    Route::get('/price-settings', ShowPriceSettingsController::class)->middleware('right:gegevens.inkoopprijzen')->name('articles.price-settings.show');
    Route::get('/price-overview', PriceOverviewController::class)->middleware('right:gegevens.inkoopprijzen')->name('articles.price-overview');
    Route::get('/price-overview/export', ExportPriceOverviewController::class)->middleware('right:gegevens.inkoopprijzen')->name('articles.price-overview.export');
});

// Price proposals (TAK-0165): the list "Prijzen na te kijken" and Overnemen/Negeren for one article or a selection.
Route::middleware(['auth:sanctum', 'throttle:30,1,price-proposals', 'right:artikelen'])->prefix('articles/price-proposals')->group(function (): void {
    Route::get('/', [PriceProposalsController::class, 'index'])->middleware('right:gegevens.inkoopprijzen')->name('articles.price-proposals.index');
    Route::post('/accept', [PriceProposalsController::class, 'accept'])->middleware(['right:artikelen.prijzen', 'right:gegevens.inkoopprijzen'])->name('articles.price-proposals.accept');
    Route::post('/dismiss', [PriceProposalsController::class, 'dismiss'])->middleware(['right:artikelen.prijzen', 'right:gegevens.inkoopprijzen'])->name('articles.price-proposals.dismiss');
});

// Uploads are heavier than other calls and get a lower limit.
Route::middleware(['auth:sanctum', 'throttle:30,1', 'right:artikelen'])->prefix('articles')->group(function (): void {
    Route::put('/{article}/image/thumb', StoreThumbController::class)->whereUuid('article')->name('articles.image.thumb');
    Route::post('/{article}/image', StoreImageController::class)->whereUuid('article')->name('articles.image.store');
    Route::post('/{article}/documents', StoreDocumentController::class)->whereUuid('article')->name('articles.documents.store');
    Route::post('/{article}/documents/specs', ReadDocumentSpecsController::class)->whereUuid('article')->name('articles.documents.specs');
    Route::post('/{article}/documents/variants', ReadSeriesVariantsController::class)->whereUuid('article')->name('articles.documents.variants');
    Route::post('/{article}/documents/pump-curves', ReadPumpCurvesController::class)->whereUuid('article')->name('articles.documents.pump-curves');
});

Route::middleware(['auth:sanctum', 'throttle:30,1', 'right:artikelen'])->prefix('articles')->group(function (): void {
    Route::put('/price-settings', UpdatePriceSettingsController::class)->middleware(['right:instellingen', 'right:gegevens.inkoopprijzen'])->name('articles.price-settings.update');
    // Merging categories deletes the merged ones, so it needs `beheer` (Melding: TAK-0195).
    Route::post('/categories/merge/preview', PreviewCategoryMergeController::class)->middleware('right:artikelen.volledig')->name('articles.categories.merge.preview');
    Route::post('/categories/merge', MergeCategoriesController::class)->middleware('throttle:10,1,articles-merge-categories')->middleware('right:artikelen.volledig')->name('articles.categories.merge');
    // Beheer > Specificaties (TAK-0160): the attributes and which categories have them.
    Route::post('/spec-attributes', StoreSpecAttributeController::class)->middleware('right:artikelen.volledig')->name('articles.spec-attributes.store');
    Route::put('/spec-attributes/{specAttribute}', UpdateSpecAttributeController::class)->whereUuid('specAttribute')->middleware('right:artikelen.volledig')->name('articles.spec-attributes.update');
    Route::delete('/spec-attributes/{specAttribute}', DeleteSpecAttributeController::class)->whereUuid('specAttribute')->middleware('right:artikelen.volledig')->name('articles.spec-attributes.destroy');
    Route::put('/categories/{category}/specs', UpdateCategorySpecsController::class)->whereUuid('category')->middleware('right:artikelen.volledig')->name('articles.categories.specs.update');
});

// Labels (ADR 0111): templates are read and labels printed with `voorraad`, the templates are changed with `beheer`.
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:artikelen', 'module:etiketten'])->prefix('articles')->group(function (): void {
    Route::get('/label-templates', ShowLabelTemplatesController::class)->name('articles.label-templates.show');
    Route::post('/labels', PrintLabelsController::class)->withoutMiddleware('right:artikelen')->middleware('right:artikelen.inzien')->name('articles.labels.print');
});
Route::middleware(['auth:sanctum', 'throttle:30,1', 'right:artikelen', 'module:etiketten'])->prefix('articles')->group(function (): void {
    Route::put('/label-templates', UpdateLabelTemplatesController::class)->middleware('right:instellingen')->name('articles.label-templates.update');
});

// Excel in and out: the whole catalogue is read or written, so these have a limit of their own.
Route::middleware(['auth:sanctum', 'throttle:20,1,articles-transfer', 'right:artikelen'])->prefix('articles')->group(function (): void {
    Route::get('/export', ExportArticlesController::class)->middleware('right:artikelen.importexport')->name('articles.export');
    Route::get('/export/choices', ExportChoicesController::class)->middleware('right:artikelen.importexport')->name('articles.export.choices');
    Route::get('/import/template', ImportTemplateController::class)->middleware('right:artikelen.importexport')->name('articles.import.template');
    Route::post('/import', ImportArticlesController::class)->middleware('right:artikelen.importexport')->name('articles.import');
    Route::get('/import-new/template', NewImportTemplateController::class)->middleware(['right:artikelen.importexport', 'right:artikelen.prijzen'])->name('articles.import-new.template');
    Route::post('/import-new', ImportNewArticlesController::class)->middleware(['right:artikelen.importexport', 'right:artikelen.prijzen'])->name('articles.import-new');
    Route::get('/specs/export', ExportSpecsController::class)->middleware('right:artikelen.importexport')->name('articles.specs.export');
    Route::post('/specs/import', ImportSpecsController::class)->middleware('right:artikelen.importexport')->name('articles.specs.import');
});

/** "Past bij" links between articles: only with the module on (Beheer > Modules). */
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:artikelen', 'module:gerelateerde-artikelen'])->prefix('articles')->group(function (): void {
    Route::get('/related-lookup-run', ShowRelatedLookupRunController::class)->name('articles.related-lookup-run.show');
    Route::post('/related-lookup-run', StartRelatedLookupRunController::class)->middleware('throttle:6,60,articles-related-lookup-run')->middleware('right:artikelen.volledig')->name('articles.related-lookup-run.start');
    Route::post('/related-lookup-run/stop', StopRelatedLookupRunController::class)->name('articles.related-lookup-run.stop');
    Route::get('/{article}/related', ShowRelatedController::class)->whereUuid('article')->name('articles.related.show');
    Route::put('/{article}/related', UpdateRelatedController::class)->whereUuid('article')->name('articles.related.update');
});
