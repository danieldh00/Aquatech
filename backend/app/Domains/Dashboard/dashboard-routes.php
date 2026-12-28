<?php

use App\Domains\Dashboard\Http\ResendFailedMailController;
use App\Domains\Dashboard\Http\SearchController;
use App\Domains\Dashboard\Http\ShowInstallationController;
use App\Domains\Dashboard\Http\ShowKpisController;
use App\Domains\Dashboard\Http\ShowKpiSettingsController;
use App\Domains\Dashboard\Http\ShowOpenTasksController;
use App\Domains\Dashboard\Http\UpdateKpiSettingsController;
use Illuminate\Support\Facades\Route;

/*
 * KPIs on the dashboard of administrators (ADR 0119): the tiles need `beheer` (and stay empty while the module
 * dashboard-cijfers is off); every KPI also follows its own module and right. Choosing which KPIs show, in which order and over which period is Beheer.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,kpis', 'right:rapportages'])->group(function (): void {
    Route::get('/kpis', ShowKpisController::class)->name('dashboard.kpis');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,kpi-settings', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::get('/dashboard-kpis', ShowKpiSettingsController::class)->name('dashboard.kpi-settings.show');
});

Route::middleware(['auth:sanctum', 'throttle:20,1,settings-write', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::put('/dashboard-kpis', UpdateKpiSettingsController::class)->name('dashboard.kpi-settings.update');
});

/* The search box of the sidebar: one request per keystroke pause; every kind follows its own right and module. */
Route::middleware(['auth:sanctum', 'throttle:60,1,search'])->get('/search', SearchController::class)->name('dashboard.search');

/* Open tasks for the dashboard block and the bell; every task follows its own right and module. */
Route::middleware(['auth:sanctum', 'throttle:120,1,tasks'])->get('/tasks', ShowOpenTasksController::class)->name('dashboard.tasks');

/* An undelivered mail once more (TAK-0540): as tight as sending the document itself; FailedMails asks the rights of its kind. */
Route::middleware(['auth:sanctum', 'throttle:10,1,tasks-mail', 'right:offertes.versturen|facturen.bewerken|verkooporders.bewerken|inkoop.versturen|planning.bewerken'])
    ->post('/tasks/mail/{kind}/{id}', ResendFailedMailController::class)->whereAlpha('kind')->whereUuid('id')->name('dashboard.tasks.mail');

/* The start page of the menu group Installatie (TAK-0351): whoever sees one of its screens; every block follows its own right and module. */
Route::middleware(['auth:sanctum', 'throttle:120,1,installation', 'right:werkorders.inzien|planning.inzien|plannen.inzien'])->get('/installation', ShowInstallationController::class)->name('dashboard.installation');
