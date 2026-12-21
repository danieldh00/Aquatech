<?php

namespace App\Domains\Stock\Booking;

use App\Domains\Stock\StockText;
use RuntimeException;

/**
 * More articles than one page of "Voorraad boeken" can hold.
 */
final class BookingTooLarge extends RuntimeException
{
    public function __construct(int $max)
    {
        parent::__construct(StockText::get('book_too_large', ['max' => $max]));
    }
}
