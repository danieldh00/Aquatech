<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Mcp\ArticleCatalogue;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ShopPricer;

/**
 * prijs_voor_klant: what a customer pays for one or more articles, with the free stock. The quote price is the sale
 * price of the article; the webshop price comes only from ShopPricer, the one place with the price rules (ADR 0016,
 * 0045): business price, category, tier and wholesale discount.
 */
final class PriceForCustomerTool implements McpTool
{
    private const int MAX_CODES = 25;

    public function __construct(
        private readonly McpLookups $lookups,
        private readonly CustomerDirectory $customers,
        private readonly ArticleCatalogue $catalogue,
        private readonly ShopPricer $pricer,
    ) {}

    public function name(): string
    {
        return 'prijs_voor_klant';
    }

    public function scopes(): array
    {
        return ['artikelen.lezen', 'klanten.lezen'];
    }

    public function rights(): array
    {
        return ['offertes.inzien'];
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Prijs voor een klant',
            'description' => 'Wat een klant betaalt voor één of meer artikelen (codes uit zoek_artikelen), met de beschikbare voorraad. Geeft de offerteprijs '
                .'(die maak_concept_offerte gebruikt) en de webshopprijs voor deze klant: prijsafspraken (prijsgroep en maatwerk), zakelijke prijs en staffel tellen daar mee.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'klantId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Id uit zoek_klant.'],
                    'artikelen' => [
                        'type' => 'array', 'minItems' => 1, 'maxItems' => self::MAX_CODES,
                        'items' => ['type' => 'object', 'properties' => ['artikelcode' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40], 'aantal' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999, 'default' => 1]],
                            'required' => ['artikelcode'], 'additionalProperties' => false],
                    ],
                ],
                'required' => ['klantId', 'artikelen'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('lezen', $call)) {
            return ToolResult::error(ToolLimits::READS_LIMITED);
        }
        $customer = $this->lookups->customer(ToolInput::text($arguments['klantId'] ?? null, 64));
        $profile = $customer === null ? null : $this->customers->pricingProfile($customer->id);
        if ($customer === null || $profile === null) {
            return ToolResult::error('Deze klant bestaat niet. Zoek opnieuw met zoek_klant.');
        }
        $wanted = [];
        foreach (array_slice(is_array($arguments['artikelen'] ?? null) ? $arguments['artikelen'] : [], 0, self::MAX_CODES) as $entry) {
            $code = ToolInput::text(is_array($entry) ? ($entry['artikelcode'] ?? null) : null, 40);
            if ($code !== '') {
                $wanted[] = ['code' => $code, 'qty' => ToolInput::int(is_array($entry) ? ($entry['aantal'] ?? null) : null, 1, 9999, 1)];
            }
        }
        if ($wanted === []) {
            return ToolResult::error('Geef minstens één artikelcode.');
        }

        $business = $customer->customer_group === Customer::BUSINESS;
        $items = [];
        $toPrice = [];
        foreach ($wanted as $entry) {
            $match = $this->catalogue->find($entry['code']);
            if ($match === null) {
                $items[] = ['artikelcode' => $entry['code'], 'gevonden' => false];

                continue;
            }
            $article = $match['article'];
            if ($match['is_group']) {
                $items[] = ['artikelcode' => $article['code'], 'naam' => $article['name'], 'gevonden' => true, 'let_op' => 'Dit artikel heeft subartikelen: vraag de prijs per subartikelcode.'];

                continue;
            }
            $toPrice[] = ['code' => $article['code'], 'qty' => $entry['qty']];
            $items[] = [
                'artikelcode' => $article['code'], 'naam' => $article['name'], 'gevonden' => true, 'aantal' => $entry['qty'], 'eenheid' => $article['unit'] !== '' ? $article['unit'] : 'st',
                'offerteprijsExclBtw' => ToolInput::euros($article['price_cents']), 'btw' => $article['vat_rate'], 'beschikbaar' => $article['available'], 'webshop' => null,
            ];
        }

        $shopLines = [];
        if ($toPrice !== []) {
            // Per quantity on its own: the pricer adds equal codes up, so 1 and 100 in one cart would both get the price of 101.
            $carts = [];
            foreach ($toPrice as $entry) {
                $carts[$entry['qty']][$entry['code']] = $entry;
            }
            foreach ($carts as $quantity => $cart) {
                foreach ($this->pricer->price(array_values($cart), Buyer::fromProfile($profile))['lines'] as $line) {
                    $shopLines[$quantity][ToolInput::fold($line['base_code'])] = $line;
                }
            }
        }
        foreach ($items as $index => $item) {
            $line = isset($item['aantal']) ? ($shopLines[$item['aantal']][ToolInput::fold((string) $item['artikelcode'])] ?? null) : null;
            if ($line === null) {
                continue;
            }
            $shop = ['prijsExclBtw' => ToolInput::euros($line['unit_excl_cents']), 'prijsInclBtw' => ToolInput::euros($line['unit_incl_cents'])];
            if ($line['discount_bp'] > 0) {
                $shop['kortingProcent'] = $line['discount_bp'] / 100;
                $shop['kortingVia'] = $line['discount_source'];
            }
            $problem = $line['wholesale']['problem'] ?? null;
            if (is_string($problem)) {
                $shop['let_op'] = $problem;
            }
            $items[$index]['webshop'] = $shop;
        }

        return ToolResult::ok([
            'klant' => $customer->name, 'klantgroep' => $business ? 'zakelijk' : 'particulier', 'groothandel' => $profile['wholesale'], 'artikelen' => $items,
            'uitleg' => 'offerteprijsExclBtw = de prijs in een offerte. webshop = wat de klant in de webshop betaalt (null als het artikel niet in de webshop staat).',
        ]);
    }
}
