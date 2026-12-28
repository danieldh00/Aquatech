<?php

use App\Domains\Audit\Http\ListAuditController;
use Illuminate\Support\Facades\Route;

/* Auditlog: Beheer > Systeem > Logboeken > Auditlog. Read only, right `beheer`. */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:systeem'])->prefix('admin/audit')->group(function (): void {
    Route::get('/', ListAuditController::class)->name('audit.index');
});
