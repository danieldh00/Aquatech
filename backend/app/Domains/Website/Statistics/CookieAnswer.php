<?php

namespace App\Domains\Website\Statistics;

/** How often the cookie notice was shown, accepted and refused on one day. */
final class CookieAnswer extends DayTotal
{
    protected $table = 'site_cookie_answers';

    public static function add(CookieEvent $event): void
    {
        self::addOne($event, 'site_cookie_answers.times + 1');
    }
}
