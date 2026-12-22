<?php

use App\Domains\Settings\Http\ExportAiUsageController;
use App\Domains\Settings\Http\PreviewDocumentLayoutController;
use App\Domains\Settings\Http\ShowAiUsageController;
use App\Domains\Settings\Http\ShowCaptchaController;
use App\Domains\Settings\Http\ShowDocumentLayoutController;
use App\Domains\Settings\Http\ShowModulesController;
use App\Domains\Settings\Http\ShowSettingsController;
use App\Domains\Settings\Http\ShowThemeController;
use App\Domains\Settings\Http\TestAiKeyController;
use App\Domains\Settings\Http\TestCaptchaSecretController;
use App\Domains\Settings\Http\ThemeCssController;
use App\Domains\Settings\Http\UpdateCaptchaController;
use App\Domains\Settings\Http\UpdateDocumentLayoutController;
use App\Domains\Settings\Http\UpdateModulesController;
use App\Domains\Settings\Http\UpdateSettingsController;
use App\Domains\Settings\Http\UpdateThemeController;
use Illuminate\Support\Facades\Route;

/*
 * Beheer > Instellingen, Modules, Kleuren, Documentopmaak and Captcha en spam: only with the right `instellingen` (2FA mandatory with it).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::get('/settings', ShowSettingsController::class)->name('settings.index');
    Route::get('/modules', ShowModulesController::class)->name('settings.modules.index');
    Route::get('/theme', ShowThemeController::class)->name('settings.theme.show');
    Route::get('/document-layout', ShowDocumentLayoutController::class)->name('settings.document-layout.show');
    Route::get('/captcha', ShowCaptchaController::class)->name('settings.captcha.show');
});

Route::middleware(['auth:sanctum', 'throttle:20,1,settings-write', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::put('/settings', UpdateSettingsController::class)->name('settings.update');
    Route::put('/modules', UpdateModulesController::class)->name('settings.modules.update');
    Route::put('/theme', UpdateThemeController::class)->name('settings.theme.update');
    Route::put('/document-layout', UpdateDocumentLayoutController::class)->name('settings.document-layout.update');
    Route::put('/captcha', UpdateCaptchaController::class)->name('settings.captcha.update');
});

// Testing a key calls an outside service: a tight limit of its own.
Route::middleware(['auth:sanctum', 'throttle:10,1,settings-test-key', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::post('/settings/test-ai', TestAiKeyController::class)->name('settings.test-ai');
    Route::post('/captcha/test', TestCaptchaSecretController::class)->name('settings.captcha.test');
    Route::post('/document-layout/preview', PreviewDocumentLayoutController::class)->name('settings.document-layout.preview');
});

// Public on purpose: the sign-in page uses the colours too. Only colours, nothing secret.
Route::middleware(['throttle:120,1,theme-css'])->group(function (): void {
    Route::get('/theme.css', ThemeCssController::class)->name('settings.theme-css');
});

/* AI-kosten: Beheer > Systeem > AI-kosten. Read only, right `instellingen`. */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:instellingen'])->prefix('admin/ai-usage')->group(function (): void {
    Route::get('/', ShowAiUsageController::class)->name('ai-usage.show');
    Route::get('/export', ExportAiUsageController::class)->name('ai-usage.export');
});
