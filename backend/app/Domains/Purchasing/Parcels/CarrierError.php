<?php

namespace App\Domains\Purchasing\Parcels;

use RuntimeException;

/**
 * A carrier could not be reached or refused the question (Melding: TAK-0649): the same for every parcel of that carrier.
 */
final class CarrierError extends RuntimeException
{
    public const string KEY = 'sleutel';

    public const string LIMIT = 'limiet';

    public const string DOWN = 'storing';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
