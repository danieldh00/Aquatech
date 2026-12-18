<?php

namespace Tests\Support;

/**
 * Sets up a mail server for a test that sends quotes or invoices (TAK-0114: sending without one is refused).
 */
trait ConfiguresMail
{
    protected function configureMail(): void
    {
        config([
            'services.microsoft_graph.tenant_id' => 'tenant',
            'services.microsoft_graph.client_id' => 'client',
            'services.microsoft_graph.client_secret' => 'geheim',
            'mail.from.address' => 'kantoor@example.test',
        ]);
    }
}
