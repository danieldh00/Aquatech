<?php

use App\Domains\Webshop\Accounts\ShopSessions;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expired shop sessions (ADR 0048, ADR 0060): once a day, at night (Europe/Amsterdam).
Schedule::call(fn () => app(ShopSessions::class)->prune())
    ->name('webshop:sessies-opruimen')
    ->dailyAt('03:40')
    ->timezone('Europe/Amsterdam')
    ->withoutOverlapping();
