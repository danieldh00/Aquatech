<?php

use App\Domains\Planner\Http\DeletePlanController;
use App\Domains\Planner\Http\ListPlansController;
use App\Domains\Planner\Http\PlanHistoryController;
use App\Domains\Planner\Http\PlanSnapshotController;
use App\Domains\Planner\Http\PurgePlanController;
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
 * - Timeline, copy of an older version and purging (AVG): beheer.
 * - Sprinkler library: reading for everyone with plannen (the planner needs it), changing for beheer.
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

Route::middleware(['auth:sanctum', 'throttle:60,1,plans-admin', 'right:beheer', 'module:beregening'])->group(function (): void {
    Route::get('/plans/{plan}/history', PlanHistoryController::class)->whereUuid('plan')->name('plans.history');
    Route::get('/plans/{plan}/history/{entry}', PlanSnapshotController::class)->whereUuid(['plan', 'entry'])->name('plans.snapshot');
    Route::delete('/plans/{plan}/purge', PurgePlanController::class)->whereUuid('plan')->name('plans.purge');
    Route::put('/sprinkler-library', UpdateSprinklerLibraryController::class)->name('sprinkler-library.update');
    Route::delete('/sprinkler-library', ResetSprinklerLibraryController::class)->name('sprinkler-library.reset');
});
