<?php

namespace Tests\Unit\Domains\Invoices;

use App\Domains\Invoices\Visma\VismaPayload;
use App\Domains\Invoices\Visma\VismaSettings;
use PHPUnit\Framework\TestCase;

/**
 * Address split and redirect check of the Visma connection (ADR 0051).
 */
final class VismaPayloadTest extends TestCase
{
    public function test_address_lines_become_the_fields_of_visma(): void
    {
        $this->assertSame(
            ['address1' => 'Dorpsstraat 1', 'address2' => '', 'postal' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            VismaPayload::splitAddress("Dorpsstraat 1\n8071AA Nunspeet"),
        );
        $this->assertSame(
            ['address1' => 'Hauptstraße 5', 'address2' => 'Hinterhaus', 'postal' => '10115', 'city' => 'Berlin', 'country' => 'DE'],
            VismaPayload::splitAddress("Hauptstraße 5\nHinterhaus\n10115 Berlin\nDE"),
        );
        $this->assertSame('', VismaPayload::splitAddress(null)['address1']);
    }

    public function test_redirect_uri_must_be_https_on_the_return_page(): void
    {
        $this->assertSame('https://hub.example.com/app/beheer/koppelingen/visma/terug', VismaSettings::cleanRedirect('https://Hub.Example.com/app/beheer/koppelingen/visma/terug'));
        $this->assertSame('', VismaSettings::cleanRedirect('http://hub.example.com/app/beheer/koppelingen/visma/terug'));
        $this->assertSame('', VismaSettings::cleanRedirect('https://user:pw@hub.example.com/app/beheer/koppelingen/visma/terug'));
        $this->assertSame('', VismaSettings::cleanRedirect('https://hub.example.com/elders'));
    }
}
