<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ImportLegacyCustomersTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_a_connection_the_command_fails_clearly(): void
    {
        config(['database.connections.legacy' => null]);

        $this->artisan('klanten:import-oud')->expectsOutputToContain('Geef --url')->assertFailed();
    }

    public function test_an_unreachable_old_database_fails_without_touching_the_new_one(): void
    {
        $this->artisan('klanten:import-oud', ['--url' => 'postgres://nobody:none@127.0.0.1:1/none'])->expectsOutputToContain('Overnemen mislukt')->assertFailed();
    }
}
