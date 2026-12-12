# ADR 0116: Bewaking en meldingen in de nieuwe stack

**Status:** geldig · **Besluit van:** de bouwer (uitwerking van de bestaande bewaking van de oude app) · **Vult aan:** ADR 0059 (begrensde uitgang), ADR 0085 (instellingen overnemen), ADR 0114/0115 (back-ups)

## Aanleiding
De oude app had Beheer > Systeem > Bewaking (`hub/backend/src/platform/monitoring*.js`): controles op server, back-ups en
koppelingen, incidenten met hoogstens één open per controle en meldingen per mail, webhook en heartbeat. De instelling
`monitoring` stond na de overname geparkeerd. De nieuwe stack heeft geen vrije uitgang (ADR 0059) en draait de rondes in
een eigen `scheduler`-container.

## Besluit
- **Domein `backend/app/Domains/Monitoring`**, tabel `monitor_incidents` (migratie 0600): per incident controle, ernst
  (`fout`|`waarschuwing`), stand (`open`|`opgelost`), titel, bericht, eerste en laatste keer, aantal, momenten van melding,
  herinnering en herstelmelding en `notify_error`. Een gedeeltelijke unieke index (`tenant_id`, `check_key`) waar de stand
  `open` is houdt het bij één open incident per controle; een gelijktijdige tweede poging werkt het bestaande bij.
- **Meldregels zoals voorheen** (`Monitor::apply`): melding bij openen, bij een zwaardere ernst (waarschuwing naar fout), een
  herinnering na `reminder_hours` (0 = nooit) en een herstelmelding (als `notify_recovery` aan staat en er eerder een melding
  ging). Een gedempte controle of de bewaking uit: het incident wordt wel bijgehouden, er gaat niets uit. Een mislukte
  melding komt in `notify_error` en het log, nooit als nieuw incident; ook een volledig mislukte poging telt als poging.
- **Mail direct, niet via de wachtrij**: een melding moet ook aankomen als de wachtrij zelf stilstaat. De ronde in de
  scheduler verstuurt `MonitoringMail` met de bestaande Graph-mailer (`Mail::send`). Zonder mailinstelling: overgeslagen
  (geen fout). Titels en berichten gaan door `MonitoringText::redact` (zelfde patronen als de oude `redact`): geen geheimen.
- **Webhook en heartbeat alleen naar vaste hosts.** De app kan alleen naar hosts op de `uitgang`-lijst; een vrij ingevuld
  adres zou nooit aankomen. `MonitoringHosts` noemt de toegestane hosts: webhook `hooks.slack.com`, heartbeat `hc-ping.com`
  (Healthchecks.io, `/fail` bij een open fout). Beide staan in `ops/docker/web/egress.conf` en als alias in `ops/compose.yaml`.
  Het formulier weigert een ander adres (422); https, zonder gebruiker, wachtwoord of poort, geen omleidingen, 10 s.
  Een nieuwe host = één regel in `MonitoringHosts` + een regel in egress.conf + een alias (smoke-test controleert de laatste twee).
- **Controles** (`MonitoringChecks`), elk met eigen interval: database (5 min, traag boven `db_slow_ms`), schijfruimte van de
  opslag en de back-upmap (15), back-up op de server via `BackupStatus::summary()` (60, ouder dan `backup_max_hours` = fout),
  Drive-kopie en de controle daarvan (60), wachtrij (5: een taak die langer dan `queue_max_minutes` wacht = de worker draait
  niet), mislukte achtergrondtaken in het laatste uur (`failed_jobs`, 5; vervangt de oude telling van 500-antwoorden), mail
  (15; token bij Microsoft hoogstens 1x per uur), Mollie (15; sleutel zonder webadres = fout, sleutelcontrole hoogstens 1x per
  uur), Visma (15; logboek van 24 uur zoals de oude controle) en DPD (60; aan maar onvolledig). Dure controles bewaren hun
  uitkomst een uur per instelling (alleen een hash als vingerafdruk). Een controle die gooit wordt "Controle zelf mislukt".
- **Planning**: `routes/console.php` draait de ronde elke 5 minuten (`withoutOverlapping`, eigen lock). De eerste 2 minuten
  na de start van de scheduler-container (uit `/proc/1/stat`: `schedule:work` start elke minuut een nieuw proces) alleen de
  heartbeat. Het scherm waarschuwt als de laatste ronde ouder is dan 15 minuten; staat de scheduler stil, dan blijft ook de
  heartbeat uit en slaat de externe dienst alarm.
- **Scherm** Beheer > Systeem > Bewaking (`/app/beheer/systeem/bewaking`, recht `beheer`): stand, openstaande problemen,
  controles met Dempen, instellingen (aan/uit, ontvangers, webhook, heartbeat, herinnering, herstelmelding, drempels),
  *Nu controleren* (alle controles meteen), testmelding per kanaal en de geschiedenis met *Meer laden* en Excel. API onder
  `/api/admin/monitoring` (lezen 60/min, *Nu controleren* en testmelding 6/min); audit `bewaking_instellingen`,
  `bewaking_testmelding`, `bewaking_export`, zonder adressen.
- **Overname** (`MonitoringSettings::takeOver`, in `LegacySettingsImport`): ontvangers, aan/uit, herinnering, herstelmelding,
  gedempte controles en drempels uit de oude `monitoring`; alleen als hier nog niets staat. Een webhook- of heartbeat-adres
  buiten de toegestane hosts blijft leeg en de uitslag van de overname zegt dat.

## Gevolgen
- Een webhook naar Teams, Discord of een eigen server kan pas na een nieuwe host op de uitgang-lijst.
- Geen platform/omgeving-splitsing meer: er is één organisatie (ADR 0011); alle controles staan onder die organisatie.
- Niet overgenomen: controles op dingen die de nieuwe stack niet heeft (hersteltest met docker, WAL, update-script,
  RLS, proxy, webshop-synchronisatie WooCommerce, AI-dienst). HTTP-500's tellen vraagt een haak in de foutafhandeling
  (kernbestand `bootstrap/app.php`); dat staat open.
