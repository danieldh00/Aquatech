<?php

namespace App\Domains\Website\Statistics;

/** How often visitors clicked on the phone number and on WhatsApp on one day. */
final class ContactClick extends DayTotal
{
    protected $table = 'site_contact_clicks';

    public static function add(ContactWay $way): void
    {
        self::addOne($way, 'site_contact_clicks.times + 1');
    }
}
