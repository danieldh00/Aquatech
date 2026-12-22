<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;

/** zoek_klant: customers on name, company, e-mail, phone or address (at most 10), like the customer choice in a quote. */
final class FindCustomerTool implements McpTool
{
    public const int RESULTS = 10;

    public function __construct(private readonly McpLookups $lookups) {}

    public function name(): string
    {
        return 'zoek_klant';
    }

    public function scopes(): array
    {
        return ['klanten.lezen'];
    }

    public function rights(): array
    {
        return ['offertes.inzien', 'klanten.inzien'];
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Klant zoeken',
            'description' => 'Zoekt bestaande klanten op naam, bedrijfsnaam, e-mail, telefoon of adres (max. 10). Gebruik het id van de klant bij maak_concept_offerte.',
            'inputSchema' => ['type' => 'object', 'properties' => ['zoekterm' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Bijv. de achternaam, een straat of een e-mailadres.']], 'required' => ['zoekterm'], 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('zoeken', $call)) {
            return ToolResult::error(ToolLimits::READS_LIMITED);
        }
        $search = ToolInput::text($arguments['zoekterm'] ?? null, 100);
        if ($search === '') {
            return ToolResult::error('Geef een zoekterm.');
        }
        $items = [];
        foreach ($this->lookups->searchCustomers($search, self::RESULTS, $call->user) as $customer) {
            $items[] = [
                'id' => $customer->id, 'naam' => $customer->name, 'bedrijf' => $customer->company_name ?? '', 'email' => $customer->email ?? '',
                'telefoon' => $customer->phone ?? '', 'adres' => self::address($customer->address),
            ];
        }

        return ToolResult::ok(['klanten' => $items, 'aantal' => count($items), ...ToolResult::choiceHint(count($items), 'klant',
            'Vraag de gebruiker om een andere schrijfwijze of een straat/postcode, en of hij een nieuwe klant wil laten aanmaken. Maak niet zelf een klant aan.', self::RESULTS)]);
    }

    /** The address on one line. */
    public static function address(?string $address): string
    {
        return implode(', ', preg_split('/\s*\n\s*/', trim((string) $address), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
