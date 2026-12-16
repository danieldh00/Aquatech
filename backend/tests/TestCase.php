<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Mail is set up by default so documents can be sent; a test of "no mail server" empties these (TAK-0114). */
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.microsoft_graph.tenant_id' => 'tenant',
            'services.microsoft_graph.client_id' => 'client',
            'services.microsoft_graph.client_secret' => 'geheim',
            'mail.from.address' => 'kantoor@example.test',
        ]);
    }
}
