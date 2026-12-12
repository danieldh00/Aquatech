# Cutover-checklist

Volgorde bij de overstap van de oude app naar de nieuwe stack (ADR 0021). De eigenaar voert geen losse servercommando's uit: alles wat bij de overstap moet gebeuren draait vanzelf bij de eerste start, of als servertaak.

## Automatische eerste-start-stap
De migrate-container (`ops/docker/app/entrypoint.sh`, case `migrate`) draait na `php artisan migrate` de overnames uit de oude database. Elke overname is idempotent, draait met `--auto` (eenmalig, nooit een fout die de start stopt) en toont zijn uitkomst in Beheer.
- `mail:import-oud --auto` (ADR 0047): Graph-gegevens en het versleutelde clientgeheim.
- `voorraad:import-oud --auto` (ADR 0037): voorraadstanden, minimum, locatie, open lagen, mutaties en open reserveringen. Wacht tot de artikelen er zijn.
- `inkoop:import-oud --auto` (ADR 0036): inkooporders met regels, afgewezen voorstellen, prijslijstgeschiedenis en lijstprijzen. Wacht tot artikelen en leveranciers er zijn.
- `instellingen:import-oud --auto` (ADR 0085): alle overige instellingen (AI-sleutel, Mollie, DPD, bedrijfsprofiel, facturatie, opmaak, kleuren, webadressen, modules, ...), rollen en accounts (medewerkers en klantaccounts met wachtwoord): zelfde gebruikersnaam, e-mailadres, wachtwoord en 2FA, dus iedereen logt in zoals voorheen; geen wachtwoordmails. Elke oude waarde staat daarna ook in het archief `legacySettings`. Zonder sleutel probeert de volgende start de geheimen opnieuw.
- `klanten:import-oud --auto` (ADR 0023) en `artikelen:import-oud --auto` (ADR 0042): lezen uit het oude schema in dezelfde database (`LEGACY_DB_SCHEMA`), één keer (instellingen `customersImport` en `articlesImport`). Een mislukte stap wordt niet onthouden en de volgende start probeert opnieuw; alles is idempotent.
- `facturen:import-oud --auto` (ADR 0050): facturen met regels, nummers en opgeslagen totalen; wacht tot de klanten er zijn (`invoicesImport`).
- `factuurbetalingen:import-oud --auto` (ADR 0053): online factuurbetalingen, verstuurde betalingsherinneringen (een in de oude app onderbroken verzending wordt *mislukt*) en de herinneringsinstellingen (stappen uit `paymentReminders`, teksten uit de oude mailopmaak); wacht op facturen en instellingen.
- `visma:import-oud --auto` (ADR 0051): welke facturen en klanten al in Visma staan, keuzes, app-gegevens, clientgeheim en verbinding; wacht tot de facturen er zijn (`vismaImport`), zonder sleutel probeert de volgende start het opnieuw.
- `ai-koppeling:import-oud --auto` (ADR 0065): gekoppelde AI-apps (alleen de SHA-256 van codes en tokens). Een koppeling waarvan de gebruiker hier nog niet bestaat, wacht tot de volgende start (`aiConnectorImport`).
- `offertes:import-oud --auto` (ADR 0070): offertes met nummer, status, akkoord met handtekening en regels; na de facturen (`invoicesImport`). De SHA-256 van een klantlink blijft, dus links die klanten al hebben blijven werken (oude pagina `/app/openbaar/offerte.html` stuurt door naar `/app/offerte`). Neemt ook het bedrijfsprofiel (`quoteProfile`) en de offerte-instellingen over als die hier nog leeg zijn. Klaar = `quotesImport`.
- `werkorders:import-oud --auto` (ADR 0080): werkorders (zelfde id en nummer), geboekte uren en materiaalverbruik; wacht tot klanten en voorraad er zijn (`workOrdersImport`). Materiaal dat de oude app al afboekte telt als afgeboekt, zodat niets dubbel van de voorraad gaat.
  Sinds ADR 0081 neemt dezelfde stap ook de afspraaklinks (token opnieuw versleuteld, oude links blijven werken) en de foto's van werkorders over. Daarvoor is de hoofdsleutel van de oude app nodig (`LEGACY_MASTER_KEY_FILE`, dezelfde als bij mail); zonder sleutel wacht de stap (`photos_waiting`) en probeert hij het bij de volgende start opnieuw.
- SPA-paden bij de overstap (ADR 0081): `/app/werkorders`, `/app/planning`, `/app/afspraak` en `/app/openbaar/afspraak.html` (stuurt door naar `/app/afspraak` met het token in het fragment) in `ops/docker/web/spa-routes.conf` zetten, zodat links in eerder verstuurde mails blijven werken.
- Elke volgende `*:import-oud` (bestellingen, ...) komt hier ook bij met `--auto`, in de volgorde van de afhankelijkheden. Een import zonder `--auto` blijft alleen de terugval met de hand.
- Voortgang per stap: `GET /api/admin/overname` (recht `beheer`; alleen aantallen). Scherm: Beheer > Systeem > *Overname oude app* (`/beheer/systeem/overname`, alleen lezen).

**Voorwaarden in de opstelling (onderdeel van de VPS-verhuizing, servertaak):**
- `LEGACY_DB_SCHEMA` wijst naar het oude schema en de rol `app_migrate` mag daarin `SELECT`.
- Het sleutelbestand van de oude app (`AQUATECH_MASTER_KEY_FILE`) is **alleen-lezen gemount in de migrate-container** en `LEGACY_MASTER_KEY_FILE` wijst ernaar. Zonder sleutel komen tenant, client en afzender wel mee, maar het clientgeheim niet (Beheer toont dan "niet gelezen"), en de volgende start probeert het opnieuw.

Volgorde: mail, instellingen, klanten, artikelen en leveranciers, voorraad, inkoop, bestellingen, facturen, Visma, factuurbetalingen, AI-koppelingen, planner, werkorders (`Status\Takeover::STEPS` en `entrypoint.sh` houden dezelfde lijst). Voorraad en inkoop slaan stil over zolang de artikelen ontbreken en proberen het bij de volgende start opnieuw; daarna nooit meer. Terugval met de hand: `php artisan voorraad:import-oud --dry-run` en `php artisan inkoop:import-oud --dry-run`, daarna zonder `--dry-run`.

## Inloggen zoals voorheen (ADR 0085)
- Bij de overstap één regel in `ops/docker/web/spa-routes.conf`: `~^/app/login(/|$) 1;`. Dan stuurt het oude inlogadres (bladwijzers) naar `/app/inloggen`. Niet eerder: tot de overstap is `/app/login` nog de inlog van de oude app.
- Controle na de overstap: als beheerder inloggen met de oude gebruikersnaam, het oude wachtwoord en de code uit de bestaande authenticator-app. Er volgt geen wachtwoordwijziging.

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

## Webshopbestellingen (ADR 0049)
Stap van de automatische eerste-start-keten, na inkoop en vóór facturen (mail, klanten, artikelen, voorraad, inkoop, webshop, facturen, …; `php artisan webshop:import-oud --auto` in de entrypoint van de migrate-container). De uitslag staat in Beheer > Systeem > Overname oude app.
1. De stap wacht zelf tot er klanten en artikelen zijn en draait één keer; de aantallen staan in de instelling `webshopImport`.
2. Handmatig als terugval: `php artisan webshop:import-oud --dry-run` en daarna zonder `--dry-run`. Opnieuw draaien is veilig en koppelt klanten en artikelen die eerder ontbraken.
3. Controle: het aantal bestellingen in Beheer > Webshop-bestellingen is gelijk aan dat in de oude app, min `orders_unreadable` en `number_clashes` uit het rapport.
