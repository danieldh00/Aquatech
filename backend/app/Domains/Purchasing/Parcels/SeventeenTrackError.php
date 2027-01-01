<?php

namespace App\Domains\Purchasing\Parcels;

use RuntimeException;

/**
 * 17TRACK could not be reached or refused the whole question. `reason`: sleutel, limiet or storing.
 */
final class SeventeenTrackError extends RuntimeException
{
    public const string KEY = 'sleutel';

    public const string LIMIT = 'limiet';

    public const string DOWN = 'storing';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
