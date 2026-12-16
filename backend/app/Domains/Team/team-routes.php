<?php

use App\Domains\Team\Http\DeleteRoleController;
use App\Domains\Team\Http\DeleteUserController;
use App\Domains\Team\Http\DisableUserController;
use App\Domains\Team\Http\EnableUserController;
use App\Domains\Team\Http\EndUserSessionsController;
use App\Domains\Team\Http\InviteToAppController;
use App\Domains\Team\Http\InviteUserController;
use App\Domains\Team\Http\ListRightsController;
use App\Domains\Team\Http\ListRolesController;
use App\Domains\Team\Http\ListUsersController;
use App\Domains\Team\Http\ResetUserTwoFactorController;
use App\Domains\Team\Http\SetPasswordController;
use App\Domains\Team\Http\StoreRoleController;
use App\Domains\Team\Http\StoreUserController;
use App\Domains\Team\Http\UpdateRoleController;
use App\Domains\Team\Http\UpdateUserController;
use Illuminate\Support\Facades\Route;

/*
 * Roles, rights and staff accounts (ADR 0020). Everything needs the right `beheer`; 2FA is mandatory with that
 * right (RequireConfirmedTwoFactor on the whole api group).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('team')->group(function (): void {
    Route::get('/rights', ListRightsController::class)->name('team.rights.index');

    Route::get('/roles', ListRolesController::class)->name('team.roles.index');
    Route::post('/roles', StoreRoleController::class)->name('team.roles.store');
    Route::put('/roles/{role}', UpdateRoleController::class)->whereUuid('role')->name('team.roles.update');
    Route::delete('/roles/{role}', DeleteRoleController::class)->whereUuid('role')->name('team.roles.destroy');

    Route::get('/users', ListUsersController::class)->name('team.users.index');
    Route::post('/users', StoreUserController::class)->name('team.users.store');
    Route::put('/users/{user}', UpdateUserController::class)->whereUuid('user')->name('team.users.update');
    Route::post('/users/{user}/disable', DisableUserController::class)->whereUuid('user')->name('team.users.disable');
    Route::post('/users/{user}/enable', EnableUserController::class)->whereUuid('user')->name('team.users.enable');
    Route::post('/users/{user}/logout', EndUserSessionsController::class)->whereUuid('user')->name('team.users.logout');
    Route::delete('/users/{user}/two-factor', ResetUserTwoFactorController::class)->whereUuid('user')->name('team.users.two-factor.reset');
});

// Sending the set-password mail again: a tight limit of its own, so an account cannot be flooded with mail.
Route::middleware(['auth:sanctum', 'throttle:5,1,team-invite', 'right:beheer'])->prefix('team')->group(function (): void {
    Route::post('/users/{user}/invite', InviteUserController::class)->whereUuid('user')->name('team.users.invite');
});

// The address of the mobile app with the steps to install it (Melding: TAK-0036): its own tight limit against mail floods.
Route::middleware(['auth:sanctum', 'throttle:5,1,team-app-invite', 'right:beheer', 'module:pwa'])->prefix('team')->group(function (): void {
    Route::post('/users/{user}/app-invite', InviteToAppController::class)->whereUuid('user')->name('team.users.app-invite');
});

// Deleting an account for good: the password again, and a tight limit of its own against guessing it.
Route::middleware(['auth:sanctum', 'throttle:5,15,team-delete-user', 'right:beheer'])->prefix('team')->group(function (): void {
    Route::delete('/users/{user}', DeleteUserController::class)->whereUuid('user')->name('team.users.destroy');
});

// Public on purpose: the user has no password yet; the one-time token from the invitation is the proof.
// Limited per IP against guessing tokens.
Route::middleware(['throttle:5,1,team-set-password'])->prefix('team')->group(function (): void {
    Route::post('/set-password', SetPasswordController::class)->name('team.set-password');
});
