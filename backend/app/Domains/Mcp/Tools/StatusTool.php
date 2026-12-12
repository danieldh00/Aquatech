<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\Webshop\Orders\WebOrder;

/**
 * status_opvragen: the status of an invoice or webshop order on number, or a list of webshop orders with one status.
 * Quotes and work orders come with their domain (golf 4); until then the tool says so.
 */
final class StatusTool implements McpTool
{
    private const array KINDS = ['offerte', 'werkorder', 'factuur', 'bestelling'];

    /** The right the app asks to see a kind of document (same as the modules). */
    private const array RIGHTS = ['offerte' => 'offertes', 'werkorder' => 'werkorders', 'factuur' => 'facturen', 'bestelling' => 'beheer'];

    /** Where the document opens in the app. */
    private const array PATHS = ['werkorder' => '/app/werkorders/', 'factuur' => '/app/facturen/', 'bestelling' => '/app/bestellingen/'];

    private const array PLURALS = ['offerte' => 'offertes', 'werkorder' => 'werkorders', 'factuur' => 'facturen', 'bestelling' => 'webshopbestellingen'];

    public function __construct(private readonly McpLookups $lookups) {}

    public function name(): string
    {
        return 'status_opvragen';
    }

    public function scopes(): array
    {
        return ['status.lezen'];
    }

    public function rights(): array
    {
        return array_values(self::RIGHTS);
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Status opvragen',
            'description' => 'De status van een offerte (bijv. OF-2026-0012), werkorder (WO-2026-0003), factuur of webshopbestelling (WEB-2026-0040) op nummer. '
                .'Alleen de soorten die de gebruiker in AquaTech mag zien. '
                .'Bij soort "bestelling" zonder nummer komt een overzicht van de webshopbestellingen met de gekozen status (standaard nieuw = openstaand), oudste eerst.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'soort' => ['type' => 'string', 'enum' => self::KINDS],
                    'nummer' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40, 'description' => 'Verplicht, behalve voor een bestellingenoverzicht.'],
                    'status' => ['type' => 'string', 'enum' => WebOrder::STATUSES, 'description' => 'Alleen voor het bestellingenoverzicht (zonder nummer); standaard nieuw.'],
                    'maxResultaten' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20, 'description' => 'Alleen voor het bestellingenoverzicht.'],
                ],
                'required' => ['soort'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('lezen', $call)) {
            return ToolResult::error(ToolLimits::READS_LIMITED);
        }
        $kind = $arguments['soort'] ?? null;
        if (! is_string($kind) || ! in_array($kind, self::KINDS, true)) {
            return ToolResult::error('Kies de soort: '.implode(', ', self::KINDS).'.');
        }
        if (! $call->can(self::RIGHTS[$kind])) {
            return ToolResult::error('Je mag in AquaTech geen '.self::PLURALS[$kind].' bekijken.');
        }
        if ($kind === 'offerte') {
            return ToolResult::error(ucfirst(self::PLURALS[$kind]).' zijn tijdelijk niet op te vragen via de AI-koppeling: AquaTech is overgezet en dit onderdeel volgt later.');
        }
        $number = ToolInput::text($arguments['nummer'] ?? null, 40);
        if ($kind === 'bestelling' && $number === '') {
            $status = $arguments['status'] ?? null;
            $list = $this->lookups->orderList(is_string($status) && in_array($status, WebOrder::STATUSES, true) ? $status : WebOrder::NEW, ToolInput::int($arguments['maxResultaten'] ?? null, 1, 50, 20));

            return ToolResult::ok(['soort' => $kind, ...$list, 'link' => Endpoints::url('/app/bestellingen')]);
        }
        if ($number === '') {
            return ToolResult::error('Geef het nummer van het document op.');
        }
        $found = match ($kind) {
            'factuur' => $this->lookups->invoiceStatus($number),
            'werkorder' => $this->lookups->workOrderStatus($number),
            default => $this->lookups->orderStatus($number),
        };
        if ($found === null) {
            return ToolResult::error("Geen {$kind} met dit nummer gevonden in deze omgeving.");
        }
        $id = is_string($found['id'] ?? null) ? $found['id'] : '';
        unset($found['id']);

        return ToolResult::ok(['soort' => $kind, ...$found, 'link' => Endpoints::url(self::PATHS[$kind].rawurlencode($id))]);
    }
}
