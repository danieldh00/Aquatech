# Cutover-checklist

Volgorde bij de overstap van de oude app naar de nieuwe stack (ADR 0021). De eigenaar voert geen losse servercommando's uit: alles wat bij de overstap moet gebeuren draait vanzelf bij de eerste start, of als servertaak.

## Automatische eerste-start-stap
De migrate-container (`ops/docker/app/entrypoint.sh`, case `migrate`) draait na `php artisan migrate` de overnames uit de oude database. Elke overname is idempotent, draait met `--auto` (eenmalig, nooit een fout die de start stopt) en toont zijn uitkomst in Beheer.
- `mail:import-oud --auto` (ADR 0047): Graph-gegevens en het versleutelde clientgeheim.
- `voorraad:import-oud --auto` (ADR 0037): voorraadstanden, minimum, locatie, open lagen, mutaties en open reserveringen. Wacht tot de artikelen er zijn. Een reservering of mutatie-koppeling waarvan de werkorder of bestelling er nog niet is, komt mee met de import van die werkorders of bestellingen (TAK-0199).
- `inkoop:import-oud --auto` (ADR 0036): inkooporders met regels, afgewezen voorstellen, prijslijstgeschiedenis en lijstprijzen. Wacht tot artikelen en leveranciers er zijn.
- `instellingen:import-oud --auto` (ADR 0085): alle overige instellingen (AI-sleutel, Mollie, DPD, bedrijfsprofiel, facturatie, opmaak, kleuren, webadressen, modules, ...), rollen en accounts (medewerkers en klantaccounts met wachtwoord): zelfde gebruikersnaam, e-mailadres, wachtwoord en 2FA, dus iedereen logt in zoals voorheen; geen wachtwoordmails. Elke oude waarde staat daarna ook in het archief `legacySettings`. Zonder sleutel probeert de volgende start de geheimen opnieuw.
- `klanten:import-oud --auto` (ADR 0023) en `artikelen:import-oud --auto` (ADR 0042): lezen uit het oude schema in dezelfde database (`LEGACY_DB_SCHEMA`), één keer (instellingen `customersImport` en `articlesImport`). Een mislukte stap wordt niet onthouden en de volgende start probeert opnieuw; alles is idempotent.
- `facturen:import-oud --auto` (ADR 0050): facturen met regels, nummers en opgeslagen totalen; wacht tot de klanten er zijn (`invoicesImport`).
- `factuurbetalingen:import-oud --auto` (ADR 0053): online factuurbetalingen, verstuurde betalingsherinneringen (een in de oude app onderbroken verzending wordt *mislukt*) en de herinneringsinstellingen (stappen uit `paymentReminders`, teksten uit de oude mailopmaak); wacht op facturen en instellingen.
- `artikelmedia:import-oud --auto` (ADR 0146): afbeeldingen (met miniatuur) en PDF's van artikelen, geopend met `LEGACY_MASTER_KEY_FILE` (zonder sleutel wachten ze tot de volgende start); direct na de artikelen.
- `meldingen:import-oud --auto` (ADR 0100): meldingen van klanten met status, antwoord en interne notitie, plus de foto's (met `LEGACY_MASTER_KEY_FILE`; zonder sleutel wachten de foto's tot de volgende start); neemt ook de seizoensherinneringen over (instelling uit het archief van de oude instellingen, en welke klant welke herinnering al kreeg, ADR 0102); wacht op de werkorders.
- `webshop-inhoud:import-oud --auto` (ADR 0138): blokken van de startpagina, menuboom en pagina's van de webshop (concept, gepubliceerd en vorige versie, opnieuw gesaneerd) en de geüploade afbeeldingen met hetzelfde id (met `LEGACY_MASTER_KEY_FILE`; zonder sleutel wachten de afbeeldingen tot de volgende start). Na de webshopbestellingen.
- `visma:import-oud --auto` (ADR 0051): welke facturen en klanten al in Visma staan, keuzes, app-gegevens, clientgeheim en verbinding; wacht tot de facturen er zijn (`vismaImport`), zonder sleutel probeert de volgende start het opnieuw.
- `ai-koppeling:import-oud --auto` (ADR 0065): gekoppelde AI-apps (alleen de SHA-256 van codes en tokens). Een koppeling waarvan de gebruiker hier nog niet bestaat, wacht tot de volgende start (`aiConnectorImport`).
- `offertes:import-oud --auto` (ADR 0070): offertes met nummer, status, akkoord met handtekening en regels; na de facturen (`invoicesImport`). De SHA-256 van een klantlink blijft, dus links die klanten al hebben blijven werken (oude pagina `/app/openbaar/offerte.html` stuurt door naar `/app/offerte`). Neemt ook het bedrijfsprofiel (`quoteProfile`) en de offerte-instellingen over als die hier nog leeg zijn. Klaar = `quotesImport`.
- `werkorders:import-oud --auto` (ADR 0080): werkorders (zelfde id en nummer), geboekte uren en materiaalverbruik; wacht tot klanten en voorraad er zijn (`workOrdersImport`). Materiaal dat de oude app al afboekte telt als afgeboekt, zodat niets dubbel van de voorraad gaat.
  Sinds ADR 0081 neemt dezelfde stap ook de afspraaklinks (token opnieuw versleuteld, oude links blijven werken) en de foto's van werkorders over. Daarvoor is de hoofdsleutel van de oude app nodig (`LEGACY_MASTER_KEY_FILE`, dezelfde als bij mail); zonder sleutel wacht de stap (`photos_waiting`) en probeert hij het bij de volgende start opnieuw.
- SPA-paden bij de overstap (ADR 0081): `/app/werkorders`, `/app/planning`, `/app/afspraak` en `/app/openbaar/afspraak.html` (stuurt door naar `/app/afspraak` met het token in het fragment) in `ops/docker/web/spa-routes.conf` zetten, zodat links in eerder verstuurde mails blijven werken.
- SPA-pad klantportaal (ADR 0083): `/app/portaal` in `spa-routes.conf` zetten (daar vallen ook meldingen, installatiedossier en seizoensherinneringen onder). SPA-pad `/app/meldingen` voor medewerkers (ADR 0100). De module Seizoensherinneringen neemt de aan/uit-stand van de oude app over (ADR 0085); zet ze in de oude app uit vóór de overstap, anders mailen beide.
- Elke volgende `*:import-oud` (bestellingen, ...) komt hier ook bij met `--auto`, in de volgorde van de afhankelijkheden. Een import zonder `--auto` blijft alleen de terugval met de hand.
- Voortgang per stap: `GET /api/admin/overname` (recht `beheer`; alleen aantallen). Scherm: Beheer > Systeem > *Overname oude app* (`/beheer/systeem/overname`, alleen lezen).

**Voorwaarden in de opstelling (onderdeel van de VPS-verhuizing, servertaak):**
- `LEGACY_DB_SCHEMA` wijst naar het oude schema en de rol `app_migrate` mag daarin `SELECT`.
  Let op RLS: het oude schema heeft policies alleen voor `aquatech_app`/`aquatech_runtime`, dus `app_migrate` ziet met alleen `SELECT` nul rijen. De proefomgeving (ADR 0095) geeft `app_migrate` daarom `BYPASSRLS`; de overstap-servertaak doet hetzelfde of voegt een leespolicy toe.
- `MAIL_ALWAYS_TO` (vangadres van de proefomgeving) staat nooit in `hub-prod`.
- Generale repetitie: de proefomgeving (ADR 0095) draait precies deze keten op een verse kopie; *Proefomgeving verversen* in de oude app doet het opnieuw.
- Het sleutelbestand van de oude app (`AQUATECH_MASTER_KEY_FILE`) is **alleen-lezen gemount in de migrate-container** en `LEGACY_MASTER_KEY_FILE` wijst ernaar. Zonder sleutel komen tenant, client en afzender wel mee, maar het clientgeheim niet (Beheer toont dan "niet gelezen"), en de volgende start probeert het opnieuw.

Volgorde: mail, instellingen, klanten, artikelen en leveranciers, afbeeldingen en PDF's van artikelen, voorraad, inkoop, bestellingen, facturen, Visma, factuurbetalingen, AI-koppelingen, planner, werkorders, meldingen (`Status\Takeover::STEPS` en `entrypoint.sh` houden dezelfde lijst). Voorraad en inkoop slaan stil over zolang de artikelen ontbreken en proberen het bij de volgende start opnieuw; daarna nooit meer. Terugval met de hand: `php artisan voorraad:import-oud --dry-run` en `php artisan inkoop:import-oud --dry-run`, daarna zonder `--dry-run`.

## Routering bij de overstap (2026-12-14, staat klaar)
- `ops/docker/web/spa-routes.conf` stuurt alle schermen van de nieuwe app naar de SPA, ook `/app/` (startpagina) en `/app/login` (oude inlogadres, bladwijzers → `/app/inloggen`). De oude app houdt alleen wat niet in de lijst staat: zijn eigen Beheer-pagina `/app/beheer/` (o.a. Systeem > Updates met de servertaken), `/app/api/` en zijn bestanden, en de webshop op `/`.
- Oude adressen met een ander adres in de nieuwe app sturen door (nginx): `/app/artikelen/` → `/app/artikelen/overzicht`, `/app/klantdossier/` → `/app/klantdossiers`, `/app/webshop-bestellingen/` → `/app/bestellingen`. Oude links `<module>/?id=<uuid>` (werkorders, offertes, facturen, bestellingen, meldingen, inkooporders, retouren, zendingen) gaan in de SPA naar `/<module>/<uuid>` (`frontend/src/router/legacy-links.ts`).
- MCP en OAuth: `/app/mcp`, `/app/oauth/*` en de `/.well-known/oauth-*`-adressen gaan naar Laravel (`$laravel_uri` in nginx.conf/laravel.conf).
- `/app/sw.js` is een service worker die de oude (offline) service worker in browsers opruimt: caches weg en zichzelf afmelden. Open pagina's laden niet opnieuw (geen verlies van invoer). Staat er in de oude offline-wachtrij (IndexedDB `aquatech-offline`, uren, picks, tellingen) nog iets, dan blijft hij staan en raakt hij niets aan: de wachtrij blijft bewaard, maar niemand verstuurt hem nog.
- **Vóór de overstap**: op elk apparaat dat de oude app offline gebruikte (telefoon magazijn, monteurs) de app online openen tot het offline-paneel geen *Wacht op verbinding* meer toont. Pas dan omzetten.
- Dit geldt ook al op de proefomgeving (zelfde image).
- Controle na de overstap: als beheerder inloggen met de oude gebruikersnaam, het oude wachtwoord en de code uit de bestaande authenticator-app. Er volgt geen wachtwoordwijziging.

## Overstap op apps01 (ADR 0095, besluit Daniël 2026-12-12)
Productie is nog niet in gebruik. Na een korte test op de proefomgeving gaat productie op apps01 meteen om; de VPS-verhuizing volgt later los.
- **Eén servertaak**: `ops/servertaken/0004-overstap.sh hub-prod`, aangeroepen door servertaak 027 van de oude app (komt in de lijst op het moment dat Daniël "overstappen" zegt, zodat het vaste commando hem niet eerder uitvoert). 027 draait eerst `0001 hub-prod <sha>` met `DB_MODE=bestaand`, `DB_HOST=postgres`, de netwerken van `aquatech-postgres` en `aquatech-cloudflared` (zelf gedetecteerd) en `IMAGE_CHANNEL=master` (er is nog geen release `stable`).
- **0004 doet**: versleutelde back-up (`pg-backup.sh`, voortaan ook schema `hub` als eigen bestand) → proefomgeving stoppen (geheugen) → rollen `app_migrate`/`app` en schema `hub` op de bestaande server (`10-roles.sh`) → `app_migrate` leesrecht op schema `aquatech` + `BYPASSRLS` (anders leest de overname nul rijen) → `0002 hub-prod --force` (migraties + overname) → shopsleutel → oude webshop op de nieuwe API (`deploy/apps01/compose.shop-api.yml` in `COMPOSE_FILE`).
- **0004 zet ook de bijwerk-timer aan** (`hub-prod-bijwerken.timer`, 0002 elk kwartier; `--terugval` zet hem uit) en taak 027 draait daarna `0005 hub-prod --installeren` (back-ups zichtbaar).
- **Daarna, zonder servercommando**: public hostname van productie in Cloudflare naar `http://hub-web:8080`.
- **De oude app blijft draaien** als achterkant voor nog niet omgezette paden, voor de webshop en als terugval. Zijn achtergrondtaken lopen door op de oude database; zet koppelingen die dubbel kunnen werken (Visma automatisch, seizoensherinneringen) in de oude app uit vóór de overstap.
- **Terugval**: `0004-overstap.sh hub-prod --terugval` (oude webshop terug op de eigen database, nieuwe stack gestopt) en de hostname terug naar `http://aquatech:3300`. Wat in de nieuwe app is ingevoerd, staat niet in de oude database.

## Mail en inloggen (ADR 0013, 0019, 0047)
1. Controleer in Beheer > Instellingen > *E-mail* dat de overname "compleet" meldt en het geheim is overgenomen.
2. *Testmail sturen*. Pas verder als de testmail binnen is.
3. Daarna pas de mails "wachtwoord instellen" versturen (uitnodigen in Gebruikers en op de klantkaart). Alleen voor accounts zonder bruikbaar oud wachtwoord: alle andere accounts loggen in met hun oude wachtwoord en 2FA-app (ADR 0085); herstelcodes zijn nieuw.
4. Terugval met de hand (alleen als servertaak): `php artisan mail:import-oud --dry-run --sleutelbestand=<pad>`, daarna zonder `--dry-run`; `php artisan gebruikers:wachtwoordlink <e-mail>` toont een link zonder mail.

## Visma (ADR 0051)
- `visma:import-oud --auto` draait vanzelf ná `facturen:import-oud` (anders gaan al geboekte facturen opnieuw naar Visma). Met de hoofdsleutel komen clientgeheim en verbinding mee; anders opnieuw verbinden in Beheer > Koppelingen > Visma.
- Bij opnieuw verbinden: zet de redirect URI `https://<webadres>/app/beheer/koppelingen/visma/terug` bij de app in het ontwikkelaarsportaal van Visma.
- Automatisch doorsturen vraagt de containers `queue` en `scheduler`.

## AI-koppeling en MCP-server (ADR 0025, 0065)
- nginx zet bij de overstap de adressen die AI-apps kennen om naar Laravel: `POST /app/mcp` → `/api/mcp`, `/app/oauth/*` → `/api/oauth/*`, `/.well-known/oauth-*` → Laravel (zie `docs/stand/2026-12-12-ai-koppeling.md`). Het pad `/app/ai-rapport/` (downloadpagina Excel-rapporten) staat al in `spa-routes.conf`.
- Bestaande koppelingen komen mee met `ai-koppeling:import-oud --auto` (hierboven). Een koppeling wacht tot de gebruiker hier bestaat; de eerste aanroep na de overstap bindt hem aan het wachtwoord van dat moment. Zolang iemands uitnodiging open staat werkt zijn koppeling niet; na het instellen van het wachtwoord weer wel, zonder opnieuw koppelen.
- Na de overstap: in Claude één vraag die `zoek_klant` gebruikt. Werkt die niet, dan de koppeling in Claude verwijderen en opnieuw toevoegen.
- Tools die pas met golf 4 terugkomen geven tot dan een leesbare melding (ADR 0065).

## Webshop (ADR 0048)
- De Node-shop krijgt een shopsleutel (`shp_`) en stuurt `X-Shop-Visitor` en, na inloggen, `X-Shop-Session` mee.
- Klanten met een account in de oude shop zetten hun wachtwoord opnieuw via *Wachtwoord vergeten* (de oude scrypt-hashes komen niet mee).

## Opslag en achtergrondrondes (ADR 0056, 0059)
- Het volume `storage` (`ops/compose.yaml`, gekoppeld op `/var/www/html/storage` in `app`, `queue` en `scheduler`) moet bij de overstap en elke image-wissel blijven bestaan. Daarin staan onder `storage/app/private/orderpick-labels/` versleutelde kopieën van DPD-labels die nog niet in de database staan: zonder dit volume kan een herdruk een tweede (betaald) DPD-pakket bestellen. De scheduler ruimt ze zelf op (elk uur, na 7 dagen weg).
- Het volume hoort in de back-up van de server mee te gaan (klein: alleen geparkeerde labels en logs; geen andere bestanden).
- Uitgaand verkeer (ADR 0059): geen Laravel-container heeft zelf een uitgang. `app`, `queue` en `scheduler` zitten op het interne netwerk `uitgang`; alleen de service `uitgang` (zelfde nginx-image als `web`) zit in `egress` en laat TLS door naar de hosts op de lijst (Mollie, DPD live en test, Microsoft-inlog en Graph, PDOK, VIES, Visma API en inlog, live en sandbox). Komt met servertaak 0002 vanzelf mee (`docker compose up`), geen eigen servertaak. Na de overstap: één testbetaling, één DPD-label in testmodus, een adres opzoeken, een testmail en in Beheer > Koppelingen > Visma de verbinding testen; lukt er één niet, kijk dan in het log van `uitgang` (`sni=<host>`). De DNS van `uitgang` gaat naar publieke resolvers (staat in `egress.conf`): uitgaand UDP/TCP 53 moet op de server open staan.
- Rondes die vanzelf draaien zodra `scheduler` loopt (geen servertaak nodig): onbetaalde bestellingen laten vervallen (elk uur), terugbetalingen afstemmen (15 min), verzendmails (5 min), geparkeerde labels opruimen (elk uur).

## Back-ups en Google Drive (ADR 0114, 0115)
- Na servertaak 0004 één keer `ops/servertaken/0005-back-ups-zichtbaar.sh hub-prod --installeren` (servertaak 027 doet dat): spiegelt de versleutelde dumps alleen-lezen naar `hub-prod/backups` en installeert de pad-unit en de uurtimer. Daarna toont Beheer > Systeem > Back-ups de lijst.
- De Drive-koppeling komt met de instellingen mee (refresh token inbegrepen). Zet in de Google Cloud Console bij de Google-app het nieuwe terugkeeradres (`<webadres>/app/beheer/koppelingen/google-drive/terug`, het scherm toont het), test de verbinding in Beheer > Systeem > Back-ups (sectie Google Drive) en zet daarna de Drive-kopie in de oude app uit. Verbreken in één van beide apps trekt de toestemming voor allebei in.
- `uitgang` laat `accounts.google.com`, `oauth2.googleapis.com` en `www.googleapis.com` door (komt met servertaak 0002 mee).

## Bewaking (ADR 0116, 0117)
- De instelling `monitoring` komt mee (ontvangers, drempels, gedempte controles). Een webhook- of heartbeat-adres mag alleen naar `hooks.slack.com` of `hc-ping.com` (uitgang-lijst); een ander oud adres blijft leeg: stel het opnieuw in bij Beheer > Systeem > Bewaking en verstuur een testmelding.
- Na de overstap de heartbeat in de oude app uitzetten (anders pingen beide apps hetzelfde adres). De controles draaien vanzelf zodra `scheduler` loopt (geen servertaak).
- `logErrorRetentionDays` komt mee en ruimt hier mislukte achtergrondtaken en opgeloste incidenten op (dagelijks 03:55).

## Webshopbestellingen (ADR 0049)
Stap van de automatische eerste-start-keten, na inkoop en vóór facturen (mail, klanten, artikelen, voorraad, inkoop, webshop, facturen, …; `php artisan webshop:import-oud --auto` in de entrypoint van de migrate-container). De uitslag staat in Beheer > Systeem > Overname oude app.
1. De stap wacht zelf tot er klanten en artikelen zijn en draait één keer; de aantallen staan in de instelling `webshopImport`.
2. Handmatig als terugval: `php artisan webshop:import-oud --dry-run` en daarna zonder `--dry-run`. Opnieuw draaien is veilig en koppelt klanten en artikelen die eerder ontbraken.
3. Controle: het aantal bestellingen in Beheer > Webshop-bestellingen is gelijk aan dat in de oude app, min `orders_unreadable` en `number_clashes` uit het rapport.
