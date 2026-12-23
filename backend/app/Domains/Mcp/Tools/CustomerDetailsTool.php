<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\Customer;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;

/**
 * klant_details: the customer card of one customer: group, wholesale discount, payment term, document language, contact
 * details and what is still open, recent quotes and recent work orders. Those last three need the right of the user
 * and the scope the user gave the AI app: the consent screen promises no more than what was ticked.
 */
final class CustomerDetailsTool implements McpTool
{
    public function __construct(private readonly McpLookups $lookups, private readonly InvoiceSettings $invoicing) {}

    public function name(): string
    {
        return 'klant_details';
    }

    public function scopes(): array
    {
        return ['klanten.lezen'];
    }

    public function rights(): array
    {
        return ['klanten.inzien'];
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Klantkaart bekijken',
            'description' => 'Geeft de klantkaart van één klant (id uit zoek_klant): klantgroep (particulier/zakelijk), groothandelskorting, betaaltermijn, documenttaal, '
                .'contactgegevens en, als de gebruiker dat in AquaTech mag zien en de koppeling daar toestemming voor heeft, het openstaande bedrag en de recente offertes en werkorders.',
            'inputSchema' => ['type' => 'object', 'properties' => ['klantId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64]], 'required' => ['klantId'], 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('lezen', $call)) {
            return ToolResult::error(ToolLimits::READS_LIMITED);
        }
        $customer = $this->lookups->customer(ToolInput::text($arguments['klantId'] ?? null, 64));
        if ($customer === null) {
            return ToolResult::error('Deze klant bestaat niet. Zoek opnieuw met zoek_klant.');
        }
        $business = $customer->customer_group === Customer::BUSINESS;
        $standardDays = $this->invoicing->get()['payment_days'];
        $card = [
            'id' => $customer->id, 'naam' => $customer->name, 'bedrijf' => $customer->company_name ?? '', 'actief' => $customer->archived_at === null,
            'klantgroep' => $business ? 'zakelijk' : 'particulier',
        ];
        if ($business) {
            $card['kvkNummer'] = $customer->kvk_number ?? '';
            $card['btwNummer'] = $customer->vat_number ?? '';
            $card['groothandel'] = $customer->wholesale ? ['korting' => $customer->wholesale_discount_bp / 100] : null;
        }
        $card += [
            'betaaltermijnDagen' => $customer->payment_days ?? $standardDays,
            'betaaltermijnBron' => $customer->payment_days === null ? 'standaard' : 'eigen afspraak',
            'documenttaal' => $customer->document_language === 'en' ? 'Engels' : 'Nederlands',
            'email' => $customer->email ?? '', 'telefoon' => $customer->phone ?? '', 'adres' => FindCustomerTool::address($customer->address),
        ];
        if ($call->allows('facturen.lezen', 'facturen.inzien')) {
            $card['openstaand'] = $this->lookups->customerBalance($customer->id);
        }
        if ($call->allows('status.lezen', 'offertes.inzien')) {
            $card['recenteOffertes'] = $this->lookups->recentQuotes($customer->id, $call->user);
        }
        if ($call->allows('status.lezen', 'werkorders.inzien')) {
            $card['recenteWerkorders'] = $this->lookups->recentWorkOrders($customer->id);
        }
        $card['link'] = Endpoints::url('/app/klanten/'.rawurlencode($customer->id));

        return ToolResult::ok($card);
    }
}
