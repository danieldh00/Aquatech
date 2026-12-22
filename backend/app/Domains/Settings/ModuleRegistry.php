<?php

namespace App\Domains\Settings;

/**
 * The switches of Beheer > Modules, taken over from the old app (hub/frontend/dashboard/modules.js, MODULES and
 * FEATURES). Not taken over (ADR 0017): Hoofdbeheer, test environments and Uitbesteden. A new module or part is one
 * line here; Beheer is always on and has no switch.
 */
final class ModuleRegistry
{
    /** Category key => title, in the order of the screen. */
    public const array CATEGORIES = [
        'verkoop' => 'Verkoop',
        'werk' => 'Planner en werk',
        'magazijn' => 'Magazijn en inkoop',
        'webshop' => 'Webshop',
        'klantcontact' => 'Klantcontact',
        'koppelingen' => 'Koppelingen',
        'app' => 'Dashboard en app',
    ];

    /** @var array<string, ModuleDefinition>|null */
    private static ?array $modules = null;

    /**
     * @return array<string, ModuleDefinition>
     */
    public static function all(): array
    {
        if (self::$modules !== null) {
            return self::$modules;
        }
        $list = [
            // Verkoop
            new ModuleDefinition('offertes', 'Offertes', category: 'verkoop', summary: 'Offertes maken, versturen en digitaal laten tekenen.'),
            new ModuleDefinition('offertesjablonen', 'Offertesjablonen', partOf: 'offertes'),
            new ModuleDefinition('offerte-opvolging', 'Automatische opvolging', partOf: 'offertes', default: false),
            new ModuleDefinition('facturen', 'Facturen', category: 'verkoop', summary: 'Facturen, creditfacturen en debiteuren.'),
            new ModuleDefinition('betalingsherinneringen', 'Betalingsherinneringen en aanmaningen', partOf: 'facturen', default: false),
            new ModuleDefinition('factuur-online-betalen', 'Online betalen (klantportaal en betaallink)', partOf: 'facturen'),
            new ModuleDefinition('aanbetaling-automatisch', 'Aanbetalingsfactuur automatisch versturen bij akkoord', partOf: 'facturen'),
            new ModuleDefinition('verkooporder-automatisch', 'Verkooporder automatisch aanmaken bij online akkoord op een offerte', partOf: 'offertes', needs: 'webshop'),
            new ModuleDefinition('nacalculatie', 'Nacalculatie', category: 'verkoop', needs: 'werkorders', summary: 'Opbrengst, kosten en marge per werkorder.'),
            // Planner en werk
            new ModuleDefinition('beregening', 'Beregeningsplanner', category: 'werk', summary: 'Tuin tekenen, sproeiers plaatsen en een stuklijst maken.'),
            new ModuleDefinition('plannen', 'Plannenoverzicht', partOf: 'beregening'),
            new ModuleDefinition('plan-herkennen-ai', 'Plan herkennen met AI', partOf: 'beregening'),
            new ModuleDefinition('tekening-indienen', 'Tekening indienen zonder account', partOf: 'beregening', default: false),
            new ModuleDefinition('planning', 'Planning', category: 'werk', summary: 'Agenda per dag, week en maand, met een afspraaklink voor de klant.'),
            new ModuleDefinition('afspraaklink', 'Afspraaklink voor de klant', partOf: 'planning'),
            new ModuleDefinition('werkorders', 'Werkorders', category: 'werk', summary: 'Uitvoering met werkstappen, uren, materiaal en foto\'s.'),
            new ModuleDefinition('werkorder-automatisch', 'Werkorder automatisch klaarzetten bij akkoord', partOf: 'werkorders'),
            new ModuleDefinition('meldingen', 'Meldingen', category: 'werk', summary: 'Storingen en onderhoudsverzoeken van klanten.'),
            // Magazijn en inkoop
            new ModuleDefinition('orderpick', 'Orderpick', category: 'magazijn', summary: 'Picken en ontvangen met scanner of telefoon.'),
            new ModuleDefinition('voorraad', 'Artikelen en voorraad', category: 'magazijn', summary: 'Artikelen, voorraadstanden, inkoop en leveranciers.'),
            new ModuleDefinition('ontvangst', 'Goederenontvangst', partOf: 'voorraad'),
            new ModuleDefinition('etiketten', 'Etiketten en streepjescodes', partOf: 'voorraad'),
            new ModuleDefinition('voorraadtelling', 'Voorraadtelling', partOf: 'voorraad'),
            new ModuleDefinition('gerelateerde-artikelen', 'Gerelateerde artikelen (Past bij en Vaak samen besteld)', partOf: 'voorraad'),
            new ModuleDefinition('inkoop-inlezen', 'Leveranciersdocument inlezen met AI', partOf: 'voorraad'),
            new ModuleDefinition('bestelvoorstellen-automatisch', 'Automatische bestelvoorstellen', partOf: 'voorraad'),
            // Webshop
            new ModuleDefinition('webshop', 'Webshop', category: 'webshop', default: false, summary: 'De eigen winkel op het hoofdadres, met de bestellingen.'),
            new ModuleDefinition('webshop-bestellen', 'Bestellen en afrekenen', partOf: 'webshop', default: false),
            new ModuleDefinition('webshop-gast', 'Bestellen als gast', partOf: 'webshop'),
            new ModuleDefinition('webshop-offerte', 'Offerte aanvragen', partOf: 'webshop'),
            new ModuleDefinition('webshop-planner', 'Planner in de webshop', partOf: 'webshop'),
            new ModuleDefinition('webshop-analytics', 'Google Analytics', partOf: 'webshop', default: false),
            new ModuleDefinition('webshop-clarity', 'Microsoft Clarity', partOf: 'webshop', default: false),
            new ModuleDefinition('webshop-voorraadmelding', 'Mail mij als het weer op voorraad is', partOf: 'webshop'),
            // Klantcontact
            new ModuleDefinition('portaal', 'Klantportaal', category: 'klantcontact', summary: 'Klanten zien hun offertes, afspraken, werkorders en facturen.'),
            new ModuleDefinition('installatiedossier', 'Installatiedossier per adres', partOf: 'portaal'),
            new ModuleDefinition('seizoensherinneringen', 'Seizoensherinneringen', partOf: 'portaal', default: false),
            new ModuleDefinition('nieuws', 'Nieuws', category: 'klantcontact', summary: 'Berichten voor collega\'s en klanten en wat er nieuw is in de app.'),
            new ModuleDefinition('klantdossier', 'Klantdossiers', category: 'klantcontact', summary: 'Alle installaties en foto\'s per klant en locatie bij elkaar.'),
            // Koppelingen
            new ModuleDefinition('visma', 'Visma eAccounting', category: 'koppelingen', needs: 'facturen', summary: 'Definitieve facturen en debiteuren doorsturen naar de boekhouding.'),
            new ModuleDefinition('ai-koppeling', 'AI-koppeling', category: 'koppelingen', default: false, summary: 'Claude of ChatGPT laten meewerken in de Hub.'),
            // Dashboard en app
            new ModuleDefinition('dashboard-cijfers', 'KPI\'s op het dashboard', category: 'app', summary: 'De tegels met cijfers bovenaan het dashboard van beheerders.'),
            new ModuleDefinition('dashboard-taken', 'Openstaande taken', category: 'app', summary: 'Het blok en de bel met wat er nog te doen ligt.'),
            new ModuleDefinition('pwa', 'Mobiele app', category: 'app', summary: 'De backoffice als app op de telefoon (adres /pwa), met snelknoppen voor planning, werkbonnen, klanten, voorraad, offertes, inkoop en het magazijn.'),
            // Parts of the mobile app (Melding: TAK-0036): each one can be switched off, and a part also needs its own module.
            new ModuleDefinition('pwa-planning', 'Planning in de app', partOf: 'pwa', needs: 'planning'),
            new ModuleDefinition('pwa-werkbon', 'Werkbon afmelden in de app', partOf: 'pwa', needs: 'werkorders'),
            new ModuleDefinition('pwa-klanten', 'Klant opzoeken in de app', partOf: 'pwa'),
            new ModuleDefinition('pwa-klantnotities', 'Klantnotities (app en klantkaart)', partOf: 'pwa'),
            new ModuleDefinition('pwa-voorraad', 'Voorraadcheck en artikel in de app', partOf: 'pwa', needs: 'voorraad'),
            new ModuleDefinition('pwa-offerte', 'Snelle offerte in de app', partOf: 'pwa', needs: 'offertes'),
            new ModuleDefinition('pwa-notities', 'Taken en notities in de app', partOf: 'pwa'),
            new ModuleDefinition('pwa-facturen', 'Openstaande facturen in de app', partOf: 'pwa', needs: 'facturen'),
            new ModuleDefinition('pwa-inkoop', 'Inkoop in de app', partOf: 'pwa', needs: 'voorraad'),
            new ModuleDefinition('pwa-magazijn', 'Picken, ontvangen en tellen in de app', partOf: 'pwa', needs: 'orderpick'),
            // Push notifications on the phone (Melding: TAK-0146): the part itself, and per kind of message a switch of its own.
            new ModuleDefinition('pwa-push', 'Pushmeldingen op de telefoon', partOf: 'pwa'),
            new ModuleDefinition('pwa-push-werkorders', 'Pushmelding: werkorder ingepland of verzet', partOf: 'pwa', needs: 'pwa-push'),
            new ModuleDefinition('pwa-push-aandacht', 'Pushmelding: nieuw bij Aandacht nodig (inkoop)', partOf: 'pwa', needs: 'pwa-push'),
            new ModuleDefinition('pwa-push-meldingen', 'Pushmelding: nieuwe klantmelding', partOf: 'pwa', needs: 'pwa-push'),
            new ModuleDefinition('pwa-push-klantnotities', 'Pushmelding: klantnotitie voor mij', partOf: 'pwa', needs: 'pwa-push'),
        ];
        $modules = [];
        foreach ($list as $module) {
            $modules[$module->key] = $module;
        }

        return self::$modules = $modules;
    }

    public static function find(string $key): ?ModuleDefinition
    {
        return self::all()[$key] ?? null;
    }
}
