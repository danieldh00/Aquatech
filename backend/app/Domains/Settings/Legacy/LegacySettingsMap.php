<?php

namespace App\Domains\Settings\Legacy;

/**
 * What happens with every setting of the old app (hub/backend/src/platform/settings.js, FIELDS) at the take-over
 * (ADR 0085). Every old key is in this list; a test fails when the old app has a key that is missing here, so nothing
 * is left behind silently. Whatever the status, the old value is always kept in the archive `legacySettings`
 * (secrets encrypted with the key of this app), so a domain that is built later reads it from there (ParkedSettings).
 *
 * - `overgenomen`: written to a setting of this app by LegacySettingsImport (only when it is not set here yet).
 * - `elders`: taken over by another step of the take-over (named in the note).
 * - `geparkeerd`: the function is not in this app yet; the value waits in the archive for the domain that builds it.
 * - `niet`: deliberately not used in this app (reason in the note); the value is still in the archive.
 */
final class LegacySettingsMap
{
    public const string TAKEN_OVER = 'overgenomen';

    public const string ELSEWHERE = 'elders';

    public const string PARKED = 'geparkeerd';

    public const string NOT_USED = 'niet';

    /** @var array<string, array{status: string, note: string}> old key => what happens with it */
    public const array MAP = [
        'accessCode' => ['status' => self::NOT_USED, 'note' => 'Geen toegangscode meer: alleen persoonlijke accounts (ADR 0013).'],
        'guestAccess' => ['status' => self::NOT_USED, 'note' => 'Geen gast per browser in de app (ADR 0013).'],
        'drawingRequests' => ['status' => self::TAKEN_OVER, 'note' => 'Module "Tekening indienen zonder account" (Beheer > Modules).'],
        'storefront' => ['status' => self::TAKEN_OVER, 'note' => 'Module "Webshop" (Beheer > Modules).'],
        'shopPlanner' => ['status' => self::TAKEN_OVER, 'note' => 'Module "Planner in de webshop".'],
        'shopOrdering' => ['status' => self::TAKEN_OVER, 'note' => 'Module "Bestellen en afrekenen".'],
        'shopShipping' => ['status' => self::TAKEN_OVER, 'note' => 'Verzendmethodes, tarieven per land en levertijden: Beheer > Webshop > Verzenden (bedragen in centen).'],
        'shopPayment' => ['status' => self::TAKEN_OVER, 'note' => 'Webadres naar shopPublicUrl, gast bestellen en offerte aanvragen naar Modules, drempel offerte aanvragen naar shopQuoteRequestMinEuro; online betalen aan/uit, op rekening, vasthouden (uren) en betalingsherinnering naar Beheer > Webshop > Betalen; rest (reservering op rekening) in het archief.'],
        'shopAnalytics' => ['status' => self::TAKEN_OVER, 'note' => 'Aan/uit naar module "Google Analytics"; meet-ID in het archief tot het analytics-scherm er is.'],
        'shopClarity' => ['status' => self::TAKEN_OVER, 'note' => 'Aan/uit naar module "Microsoft Clarity"; project-ID in het archief tot het scherm er is.'],
        'shopSeo' => ['status' => self::TAKEN_OVER, 'note' => 'Vindbaarheid webshop: Beheer > Webshop > Zoekmachines (standaard dicht tot go-live).'],
        'captcha' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Captcha en spam (ADR 0121): als Google reCAPTCHA v3 met dezelfde sitesleutel, minimumscore en gedrag bij storing.'],
        'captchaSecret' => ['status' => self::TAKEN_OVER, 'note' => 'Geheime sleutel van de captcha, versleuteld in de instelling captcha.'],
        'dpd' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > DPD verzendlabels.'],
        'dpdPassword' => ['status' => self::TAKEN_OVER, 'note' => 'Wachtwoord DPD, versleuteld in de instelling dpd.'],
        'mollieApiKey' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Instellingen > Webshop (Mollie).'],
        'anthropicApiKey' => ['status' => self::TAKEN_OVER, 'note' => 'Eigen AI-sleutel van de organisatie (ADR 0005).'],
        'aiEnabled' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'aiDailyLimit' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'aiHourlyPerIp' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'planCorpus' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel (tekeningen bewaren om de herkenning te verbeteren); de bewaarde tekeningen komen mee met planner:import-oud.'],
        'aiModel' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'aiEurCentsPerUsd' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'relatedAiModel' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'descriptionAiModel' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'descriptionBulkDailyItems' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'relatedAiDailyItems' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > AI-sleutel.'],
        'backgroundJobs' => ['status' => self::NOT_USED, 'note' => 'Stand van lopende AI-taken op de oude server; na de overstap zonder betekenis.'],
        'modules' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Modules (alleen modules die hier bestaan).'],
        'debugMode' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Instellingen > Foutopsporing.'],
        'aiConnector' => ['status' => self::TAKEN_OVER, 'note' => 'Module "AI-koppeling".'],
        'sessionIdleDays' => ['status' => self::NOT_USED, 'note' => 'Sessies werken anders: ingelogd blijven 30 dagen via de serverinstelling (ADR 0013).'],
        'sessionMaxDays' => ['status' => self::NOT_USED, 'note' => 'Sessies werken anders: ingelogd blijven 30 dagen via de serverinstelling (ADR 0013).'],
        'ipRetentionDays' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Instellingen > Bewaartermijnen.'],
        'auditRetentionDays' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Instellingen > Bewaartermijnen.'],
        'logRetentionDays' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Instellingen > Bewaartermijnen.'],
        'logErrorRetentionDays' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Instellingen > Bewaartermijnen; geldt hier voor mislukte achtergrondtaken (failed_jobs) en opgeloste incidenten van de bewaking (ADR 0117), ook de regels van het Logboek (ADR 0132: foutregels na deze termijn, de rest na logRetentionDays).'],
        'backupKeepDays' => ['status' => self::TAKEN_OVER, 'note' => 'Bewaartermijn van de kopie op Google Drive (backupDrive.keep_days, ADR 0114); de serverback-ups houdt de server zelf bij.'],
        'backupDrive' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Koppelingen > Google Drive (ADR 0115); een oud terugkeeradres vervalt en wordt het standaardadres.'],
        'backupDriveClientSecret' => ['status' => self::TAKEN_OVER, 'note' => 'Geheim van de Google-app, versleuteld in backupDriveSecrets.'],
        'backupDriveRefreshToken' => ['status' => self::TAKEN_OVER, 'note' => 'Verbinding met Google Drive, versleuteld in backupDriveSecrets; blijft werken na de overstap.'],
        'backupDriveState' => ['status' => self::TAKEN_OVER, 'note' => 'Map en account op Google Drive (backupDriveState); het oude logboek blijft in het archief.'],
        'driveRestoreTest' => ['status' => self::TAKEN_OVER, 'note' => 'Schema van de controle van de Drive-kopie (backupDriveCheck, Beheer > Back-ups); oude uitslagen in het archief.'],
        'monitoring' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Systeem > Bewaking (ADR 0116); een webhook- of heartbeat-adres buiten de uitgangslijst blijft leeg en moet opnieuw worden ingesteld.'],
        'hostTasks' => ['status' => self::NOT_USED, 'note' => 'Servertaken van de oude server; de nieuwe stack heeft eigen servertaken (ops/servertaken).'],
        'quoteProfile' => ['status' => self::TAKEN_OVER, 'note' => 'Bedrijfsgegevens op documenten (Offertes en Facturen).'],
        'quoteTemplates' => ['status' => self::TAKEN_OVER, 'note' => 'Offertes > sjablonen kiezen in de offerte-editor (opslaan en verwijderen: beheerder).'],
        'mailServer' => ['status' => self::ELSEWHERE, 'note' => 'Stap E-mailinstellingen (mail:import-oud).'],
        'mailPassword' => ['status' => self::NOT_USED, 'note' => 'SMTP-wachtwoord: mail gaat alleen via Microsoft Graph (ADR 0019).'],
        'mailGraphSecret' => ['status' => self::ELSEWHERE, 'note' => 'Stap E-mailinstellingen (mail:import-oud).'],
        'appPublicUrl' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Instellingen > Openbaar adres.'],
        'shopSource' => ['status' => self::NOT_USED, 'note' => 'WooCommerce-koppeling wordt niet omgezet (besluit Daniël 2026-12-12).'],
        'shopConsumerKey' => ['status' => self::NOT_USED, 'note' => 'WooCommerce-koppeling wordt niet omgezet (besluit Daniël 2026-12-12).'],
        'shopConsumerSecret' => ['status' => self::NOT_USED, 'note' => 'WooCommerce-koppeling wordt niet omgezet (besluit Daniël 2026-12-12).'],
        'outsourcing' => ['status' => self::NOT_USED, 'note' => 'Uitbesteden wordt niet omgezet (tussenvorm, ADR 0011).'],
        'invoicing' => ['status' => self::TAKEN_OVER, 'note' => 'Facturen > Instellingen; debiteurstart, concept bij Gereed en WooCommerce-bestellingen in het archief.'],
        'seasonReminders' => ['status' => self::TAKEN_OVER, 'note' => 'Aan/uit naar module "Seizoensherinneringen"; herinneringen (datum en tekst) naar Meldingen > Seizoensherinneringen (meldingen:import-oud); portaaladres vervalt (adres van de app).'],
        'paymentReminders' => ['status' => self::TAKEN_OVER, 'note' => 'Aan/uit naar module "Betalingsherinneringen"; stappen en dagen naar Facturen > Instellingen > Betalingsherinneringen (factuurbetalingen:import-oud).'],
        'quoteFollowUp' => ['status' => self::TAKEN_OVER, 'note' => 'Aan/uit naar module "Automatische opvolging"; dagen en aantal herinneringen worden bij het eerste gebruik uit het archief gelezen (Beheer > Instellingen > Offerte-opvolging); de mailtekst is vast.'],
        'labelTemplates' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Etiketten (sjablonen); etiketten afdrukken vanuit Artikelen.'],
        'mailLayout' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Mail-opmaak: logo, kop, kleuren en voet van alle mails. De teksten factuur_herinnering/_aanmaning/_laatste_aanmaning gaan mee naar de betalingsherinneringen; de overige teksten per mailtype blijven in het archief.'],
        'documentLayout' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Documentopmaak (logo, kleuren, voet).'],
        'categoryDiscounts' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Webshop > Zakelijke kortingen (ADR 0122): webshopcategorie op slug of menunaam naar eigen artikelcategorie, alleen als hier nog geen kortingen staan; stap Artikelen probeert het opnieuw zodra de categorieën er zijn.'],
        'deliveryRules' => ['status' => self::TAKEN_OVER, 'note' => 'Levermethodes per categorie (ADR 0093): webshopcategorie op slug naar eigen artikelcategorie; onbekende of dubbele namen vallen weg.'],
        'dashboardKpis' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Modules > KPI\'s op het dashboard (een KPI die hier niet bestaat valt weg).'],
        'purchaseProposals' => ['status' => self::TAKEN_OVER, 'note' => 'Module "Automatische bestelvoorstellen".'],
        'autoWorkOrder' => ['status' => self::TAKEN_OVER, 'note' => 'Module "Werkorder automatisch klaarzetten bij akkoord".'],
        'depositInvoice' => ['status' => self::TAKEN_OVER, 'note' => 'Module "Aanbetalingsfactuur automatisch versturen bij akkoord".'],
        'priceFactors' => ['status' => self::ELSEWHERE, 'note' => 'Stap Artikelen (artikelen:import-oud): standaardfactor en afronding, factor per leverancier en per categorie, daarna de verkoopprijzen opnieuw rekenen.'],
        'freightSettings' => ['status' => self::ELSEWHERE, 'note' => 'Stap Voorraad (voorraad:import-oud): Artikelen > Vracht (ADR 0120).'],
        'theme' => ['status' => self::TAKEN_OVER, 'note' => 'Beheer > Kleuren (een kleur met te weinig contrast blijft de standaard).'],
        'multitenancy' => ['status' => self::NOT_USED, 'note' => 'Eén vaste organisatie (tussenvorm, ADR 0011).'],
        'vismaApp' => ['status' => self::ELSEWHERE, 'note' => 'Stap Visma-koppeling (visma:import-oud).'],
        'vismaClientSecret' => ['status' => self::ELSEWHERE, 'note' => 'Stap Visma-koppeling (visma:import-oud).'],
        'visma' => ['status' => self::ELSEWHERE, 'note' => 'Stap Visma-koppeling (visma:import-oud).'],
        'vismaRefreshToken' => ['status' => self::ELSEWHERE, 'note' => 'Stap Visma-koppeling (visma:import-oud).'],
    ];

    /**
     * Module switches of this app that the old app kept in another setting (hub/frontend/dashboard/modules.js,
     * FEATURES with `setting`): module key => [old setting, field in it or null for a yes/no setting].
     *
     * @var array<string, array{0: string, 1: string|null}>
     */
    public const array MODULE_SETTINGS = [
        'offerte-opvolging' => ['quoteFollowUp', 'enabled'],
        'betalingsherinneringen' => ['paymentReminders', 'enabled'],
        'tekening-indienen' => ['drawingRequests', null],
        'werkorder-automatisch' => ['autoWorkOrder', 'enabled'],
        'aanbetaling-automatisch' => ['depositInvoice', 'enabled'],
        'bestelvoorstellen-automatisch' => ['purchaseProposals', 'enabled'],
        'webshop' => ['storefront', null],
        'webshop-bestellen' => ['shopOrdering', null],
        'webshop-gast' => ['shopPayment', 'guestCheckout'],
        'webshop-offerte' => ['shopPayment', 'quoteRequest'],
        'webshop-planner' => ['shopPlanner', null],
        'webshop-analytics' => ['shopAnalytics', 'enabled'],
        'webshop-clarity' => ['shopClarity', 'enabled'],
        'seizoensherinneringen' => ['seasonReminders', 'enabled'],
        'ai-koppeling' => ['aiConnector', null],
    ];

    /** Old keys that keep their name and simple type in this app (bool, number, choice or secret). */
    public const array SAME_KEY = [
        'mollieApiKey', 'anthropicApiKey', 'aiEnabled', 'aiDailyLimit', 'aiHourlyPerIp', 'aiModel', 'aiEurCentsPerUsd',
        'relatedAiModel', 'descriptionAiModel', 'descriptionBulkDailyItems', 'relatedAiDailyItems', 'planCorpus', 'debugMode',
        'ipRetentionDays', 'auditRetentionDays', 'logRetentionDays', 'logErrorRetentionDays',
    ];
}
