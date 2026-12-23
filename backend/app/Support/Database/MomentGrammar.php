<?php

namespace App\Support\Database;

use Illuminate\Database\Query\Grammars\PostgresGrammar;

/**
 * Writes every moment with its own offset (Melding: TAK-0414). Laravel's own format has no time zone, so PostgreSQL
 * reads it in the time zone of the session: with a server on Europe/Amsterdam every time was saved one hour (summer:
 * two hours) too early, and a value in Dutch time went wrong on a server on UTC. A date column keeps the date as
 * written: PostgreSQL ignores the offset there.
 */
final class MomentGrammar extends PostgresGrammar
{
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:sP';
    }
}
