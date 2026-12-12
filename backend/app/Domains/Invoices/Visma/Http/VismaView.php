<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\InvoiceMath;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaClient;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;

/**
 * Everything Beheer > Visma shows at once: the state, the choices, the revenue categories, the app registration
 * (never the secret, only whether it is set) and what the connection does and does not do, in plain words.
 */
final class VismaView
{
    /** What each permission at Visma means. */
    private const array SCOPE_INFO = [
        'ea:api' => ['Toegang tot de eAccounting-API', 'Basistoegang om met jouw Visma-administratie te praten.'],
        'ea:sales' => ['Verkoop', 'Klanten, artikelen, betalingstermijnen en verkoopfacturen lezen en aanmaken. AquaTech gebruikt er alleen het onderstaande van.'],
        'offline_access' => ['Blijvend verbonden', 'Je hoeft niet steeds opnieuw in te loggen. Intrekken kan altijd: met Verbinding verbreken hier, of bij Visma onder gekoppelde apps.'],
    ];

    private const array PARTS = [
        ['key' => 'customers', 'title' => 'Klanten (debiteuren)', 'direction' => 'naar', 'text' => 'Een debiteur wordt bij zijn eerste factuur een klant in Visma met hetzelfde nummer. Staat dat nummer er al met dezelfde naam, dan wordt die klant gekoppeld. Een bestaande klant wordt nooit gewijzigd.'],
        ['key' => 'invoices', 'title' => 'Verkoop- en creditfacturen', 'direction' => 'naar', 'text' => 'Definitieve facturen worden verkoopfacturen in Visma, elke regel op het artikel van zijn omzetcategorie. Visma nummert zelf; ons factuurnummer gaat mee als referentie.'],
        ['key' => 'options', 'title' => 'Artikelen en betalingstermijnen', 'direction' => 'van', 'text' => 'Alleen lezen, om hier te kunnen kiezen. Er wordt niets van bewaard behalve jouw keuze.'],
        ['key' => 'company', 'title' => 'Naam van de administratie', 'direction' => 'van', 'text' => 'Alleen lezen, één keer bij het verbinden.'],
    ];

    private const string NOT_DONE = 'AquaTech wijzigt of verwijdert niets in Visma, komt niet aan boekingen, inkoop, bank of salaris en leest geen betalingen terug.';

    /**
     * @return array<string, mixed>
     */
    public static function payload(VismaSync $sync, VismaSettings $settings, InvoiceSettings $invoicing): array
    {
        $status = $sync->status();
        $scopes = $status['settings']['scopes'] !== '' ? explode(' ', $status['settings']['scopes']) : explode(' ', VismaClient::SCOPES);
        $categories = [];
        foreach ($invoicing->get()['categories'] as $key => $category) {
            $categories[] = ['key' => $key, 'name' => $category['name'], 'rate' => (int) explode(':', $key)[1], 'group' => InvoiceMath::GROUPS[explode(':', $key)[0]] ?? $key];
        }
        $app = $settings->app();

        return [
            ...$status,
            // Always a JSON object, also without a choice yet.
            'settings' => [...$status['settings'], 'articles' => (object) $status['settings']['articles']],
            'categories' => $categories,
            'parts' => array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys(VismaSettings::PARTS), VismaSettings::PARTS),
            'app' => [...$app, 'secret_set' => $settings->clientSecret() !== '', 'default_redirect' => $settings->defaultRedirectUri()],
            'overview' => [
                'scopes' => array_map(static fn (string $key): array => ['key' => $key, 'title' => self::SCOPE_INFO[$key][0] ?? $key, 'text' => self::SCOPE_INFO[$key][1] ?? 'Toestemming die AquaTech niet kent.'], $scopes),
                'parts' => self::PARTS,
                'not_done' => self::NOT_DONE,
            ],
        ];
    }
}
