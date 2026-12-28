<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;

/** openstaande_debiteuren: who still has to pay (final, unpaid invoices), largest amount first. */
final class OpenDebtorsTool implements McpTool
{
    public function __construct(private readonly McpLookups $lookups) {}

    public function name(): string
    {
        return 'openstaande_debiteuren';
    }

    public function scopes(): array
    {
        return ['facturen.lezen'];
    }

    public function rights(): array
    {
        return ['facturen.inzien'];
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Openstaande debiteuren',
            'description' => 'Wie er nog moet betalen: definitieve, onbetaalde facturen per klant, grootste bedrag eerst, met het bedrag over de vervaldatum. '
                .'Bedragen incl. btw; van een deels gecrediteerde factuur telt alleen wat nog open staat. totaalOpenstaand, totaalTeLaat, aantalDebiteuren en aantalTeLaat gelden altijd voor alle debiteuren; '
                .'per debiteur komen hoogstens tien facturen mee (facturenGetoond tegenover aantalFacturen).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'alleenTeLaat' => ['type' => 'boolean', 'description' => 'true = alleen klanten met een factuur over de vervaldatum.'],
                    'maxResultaten' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                ],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('debiteuren', $call)) {
            return ToolResult::error('Te vaak opgevraagd dit uur. Probeer het later opnieuw of kijk in AquaTech bij Facturen.');
        }
        $out = $this->lookups->openInvoices(($arguments['alleenTeLaat'] ?? false) === true, ToolInput::int($arguments['maxResultaten'] ?? null, 1, 50, 20));

        return ToolResult::ok([...$out, 'link' => Endpoints::url('/app/facturen')]);
    }
}
