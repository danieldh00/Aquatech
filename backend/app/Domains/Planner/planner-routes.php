<?php

use App\Domains\Planner\Http\DeletePlanController;
use App\Domains\Planner\Http\Drawing\ShowDrawingFormController;
use App\Domains\Planner\Http\Drawing\ShowPublicPlannerCatalogController;
use App\Domains\Planner\Http\Drawing\SubmitDrawingController;
use App\Domains\Planner\Http\ExportPlanRequestsController;
use App\Domains\Planner\Http\ListPlanRequestsController;
use App\Domains\Planner\Http\ListPlansController;
use App\Domains\Planner\Http\PlanHistoryController;
use App\Domains\Planner\Http\PlanSnapshotController;
use App\Domains\Planner\Http\PurgePlanController;
use App\Domains\Planner\Http\Recognition\AnalyzePlanController;
use App\Domains\Planner\Http\Recognition\LearnPlanController;
use App\Domains\Planner\Http\Recognition\SavePlanCorpusController;
use App\Domains\Planner\Http\Recognition\ShowAiStatusController;
use App\Domains\Planner\Http\Recognition\ShowLearnedController;
use App\Domains\Planner\Http\RequestReviewController;
use App\Domains\Planner\Http\ResetSprinklerLibraryController;
use App\Domains\Planner\Http\ReviewPlanController;
use App\Domains\Planner\Http\ShowPlanController;
use App\Domains\Planner\Http\ShowPlannerCatalogController;
use App\Domains\Planner\Http\ShowSprinklerLibraryController;
use App\Domains\Planner\Http\StorePlanController;
use App\Domains\Planner\Http\UpdatePlanController;
use App\Domains\Planner\Http\UpdateSprinklerLibraryController;
use Illuminate\Support\Facades\Route;

/*
 * Beregeningsplanner (ADR 0075, 0076). The answers keep the shape of the old API, because the planner screen is the old
 * planner code. Right `plannen` (own plans; plannen.alle for all), module `beregening`.
 * - Saving: the planner saves by itself 4 seconds after a change, hence the roomy limit (old: 900 per hour).
 * - Review: offering is for everyone with plannen; approving needs plannen.goedkeuren.
 * - Timeline, copy of an older version and purging (AVG): plannen.volledig and plannen.alle, because these reach the plans of everyone.
 * - Sprinkler library: reading for everyone with plannen (the planner needs it), changing needs instellingen.
 */
Route::middleware(['auth:sanctum', 'throttle:900,60,plans', 'right:plannen', 'module:beregening'])->group(function (): void {
    Route::get('/plans', ListPlansController::class)->name('plans.index');
    Route::post('/plans', StorePlanController::class)->name('plans.store');
    Route::get('/plans/{plan}', ShowPlanController::class)->whereUuid('plan')->name('plans.show');
    Route::put('/plans/{plan}', UpdatePlanController::class)->whereUuid('plan')->name('plans.update');
    Route::delete('/plans/{plan}', DeletePlanController::class)->whereUuid('plan')->name('plans.destroy');
    Route::post('/plans/{plan}/review-request', RequestReviewController::class)->whereUuid('plan')->name('plans.review-request');
    Route::get('/sprinkler-library', ShowSprinklerLibraryController::class)->name('sprinkler-library.show');
    Route::get('/catalog', ShowPlannerCatalogController::class)->name('planner.catalog');
});

Route::middleware(['auth:sanctum', 'throttle:120,1,plans-review', 'right:plannen.goedkeuren', 'module:beregening'])->group(function (): void {
    Route::post('/plans/{plan}/review', ReviewPlanController::class)->whereUuid('plan')->name('plans.review');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,plans-admin', 'right:plannen.volledig', 'right:plannen.alle', 'module:beregening'])->group(function (): void {
    Route::get('/admin/plan-requests', ListPlanRequestsController::class)->name('plan-requests.index');
    Route::get('/admin/plan-requests.xlsx', ExportPlanRequestsController::class)->middleware('throttle:20,1,plan-requests-export')->name('plan-requests.export');
    Route::get('/plans/{plan}/history', PlanHistoryController::class)->whereUuid('plan')->name('plans.history');
    Route::get('/plans/{plan}/history/{entry}', PlanSnapshotController::class)->whereUuid(['plan', 'entry'])->name('plans.snapshot');
    Route::delete('/plans/{plan}/purge', PurgePlanController::class)->whereUuid('plan')->name('plans.purge');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,plans-admin', 'right:plannen.inzien', 'right:instellingen', 'module:beregening'])->group(function (): void {
    Route::put('/sprinkler-library', UpdateSprinklerLibraryController::class)->name('sprinkler-library.update');
    Route::delete('/sprinkler-library', ResetSprinklerLibraryController::class)->name('sprinkler-library.reset');
});

/*
 * Reading a plan with the AI (ADR 0078): the organisation's own key, ceiling per day (aiDailyLimit) and a tight limit
 * per user on the costly call; learning gets colour counts only, never the image (the drawing of an approved plan
 * is only kept with the measuring corpus, setting planCorpus, ADR 0118).
 */
Route::middleware(['auth:sanctum', 'right:plannen', 'module:beregening'])->prefix('plan')->group(function (): void {
    Route::get('/status', ShowAiStatusController::class)->middleware('throttle:120,1,plan-ai-read')->name('plan.ai-status');
    Route::get('/learned', ShowLearnedController::class)->middleware('throttle:120,1,plan-ai-read')->name('plan.learned');
    Route::post('/analyze', AnalyzePlanController::class)->middleware('throttle:10,10,plan-analyze')->name('plan.analyze');
    Route::post('/learn', LearnPlanController::class)->middleware('throttle:60,60,plan-learn')->name('plan.learn');
    Route::post('/corpus', SavePlanCorpusController::class)->middleware('throttle:20,60,plan-corpus')->name('plan.corpus');
});

/*
 * A drawing without an account (ADR 0078): open to visitors while the module tekening-indienen is on. Per visitor 10
 * submissions an hour; the organisation also has a daily ceiling and a ceiling on waiting drawings (DrawingSubmissions).
 */
Route::prefix('public')->group(function (): void {
    Route::get('/drawing', ShowDrawingFormController::class)->middleware('throttle:60,1,drawing-read')->name('public.drawing.show');
    Route::get('/planner-catalog', ShowPublicPlannerCatalogController::class)->middleware('throttle:60,1,drawing-read')->name('public.planner-catalog');
    Route::post('/drawing', SubmitDrawingController::class)->middleware('throttle:10,60,drawing-submit')->name('public.drawing.submit');
});
