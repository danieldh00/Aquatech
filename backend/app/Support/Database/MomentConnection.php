<?php

namespace App\Support\Database;

use Illuminate\Database\PostgresConnection;

/** The PostgreSQL connection of the app: models and query bindings write moments through MomentGrammar. */
final class MomentConnection extends PostgresConnection
{
    protected function getDefaultQueryGrammar(): MomentGrammar
    {
        return new MomentGrammar($this);
    }
}
