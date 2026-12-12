# 0051 Visma eAccounting in de nieuwe stack

Datum: 2026-12-12 · Status: aangenomen

## Context
Golf 3 zet de koppeling met Visma eAccounting om (ADR 0010). Oude bron: `hub/backend/src/verkoop/visma.js` en `visma-log.js`, het scherm stond onder Facturen > Visma. Definitieve facturen en creditfacturen gaan naar Visma als verkoopfactuur, debiteuren als klant; er komt niets terug (geen eigen boekhouding). Instellingen van koppelingen horen in Beheer > Koppelingen, niet in de module (besluit 2026-12-09). Facturen staan in ADR 0050.

## Besluit
- **Tabellen** (migratie 0420): `visma_invoices` (per factuur het Visma-id, nummer, moment of de laatste fout), `visma_customers` (per debiteur het Visma-klant-id) en `visma_log` (logboek, korte leesbare regels, herhaalde fout = teller). De oude app had de Visma-velden op `invoices` en `debtors`; hier blijven die tabellen vrij van de koppeling.
- **Instellingen** (intern, nooit in Beheer > Instellingen): `visma` (artikel per omzetcategorie, betalingstermijn voor nieuwe klanten, automatisch doorsturen, vanaf-datum, pauze en onderdelen facturen/credits/klanten), `vismaApp` (client-id, omgeving sandbox|production, redirect URI) en `vismaSecrets` (clientgeheim en refresh token, elk versleuteld met de app-sleutel). Het access token staat versleuteld in de cache. Geheimen gaan nooit terug naar de browser.
- **Eigen app-registratie per installatie** (zoals de oude app): client-id en -geheim in het scherm; wijzigen kan pas na verbreken (409 `disconnect_first`).
- **OAuth**: `POST /api/visma/connect` geeft het Visma-inlogadres met een `state` (15 min in de cache, gebonden aan de gebruiker). Visma stuurt terug naar de SPA-pagina `/app/beheer/koppelingen/visma/terug`; die stuurt `state` en `code` met de eigen sessie naar `POST /api/visma/callback`. Een directe redirect naar de API zou zonder sessie aankomen. De redirect URI moet https zijn en op dat pad eindigen; leeg = webadres van de app (`appPublicUrl`) + dat pad. Verbreken trekt het token in bij Visma (best effort).
- **Versturen**: `VismaSync` stuurt per factuur eerst de klant (als die er nog niet is en onderdeel klanten aan staat), daarna de verkoopfactuur; een credit verwijst naar de Visma-factuur van het origineel. Ontbreekt een artikel voor een omzetcategorie of de betalingstermijn, dan blijft de factuur staan met een leesbare fout in het logboek. Eén ronde tegelijk per organisatie (cache-lock), hoogstens 50 per ronde.
- **Wanneer**: met de knop (*Nu versturen*, per factuur of alles), en automatisch als `auto_sync` aan staat en niet gepauzeerd: event `InvoiceFinalized` (na de commit) zet een job in de queue (5 s vertraging), en `visma:sync` loopt elke 10 minuten in de scheduler (ook opruimen van het logboek). Alleen facturen vanaf de vanaf-datum.
- **Routes** onder `/api/visma` met `right:facturen` en `module:visma` (schrijven uit = 409 `module_off`); verbinden, terugkeer, verbreken, opties ophalen en versturen hebben een strengere limiet (10 per minuut).
- **Scherm**: Beheer > Koppelingen > Visma (`/app/beheer/koppelingen/visma`): verbinding, bediening (pauze, onderdelen), keuzes, app-gegevens, uitleg en logboek.
- **Overnemen uit de oude app**: `visma:import-oud --auto` draait vanzelf bij de eerste start, ná `facturen:import-oud` (uitkomst in `vismaImport`; zonder leesbare sleutel probeert de volgende start opnieuw). Met de hand: `php artisan visma:import-oud [--dry-run] [--sleutelbestand=]`. Neemt de koppelingen per factuur en debiteur over (zo gaat niets twee keer naar Visma), de keuzes, de app-gegevens en, met de hoofdsleutel van de oude app, het clientgeheim en het refresh token. De oude redirect URI (`/app/api/visma/callback`) komt niet mee.

## Gevolgen
- De Visma-API is in deze stack niet tegen de echte sandbox getest (de oude app ook niet); de veldnamen zijn gelijk aan de oude koppeling.
- Bij opnieuw verbinden na de overstap moet in het ontwikkelaarsportaal van Visma de nieuwe redirect URI (`…/app/beheer/koppelingen/visma/terug`) bij de app staan. Zolang het overgenomen refresh token werkt is dat niet nodig.
- `visma:import-oud` moet ná de facturen-import draaien: een factuur die er nog niet is wordt overgeslagen en zou later opnieuw naar Visma gaan. Het commando waarschuwt daarvoor. Met `--auto` wacht hij daarom op `invoicesImport`.
- Automatisch versturen vraagt een draaiende queue en scheduler (containers `queue` en `scheduler`).
- Alle Visma-aanroepen (verbinden, opties, verbreken, *Nu versturen* en automatisch) gaan via de service `uitgang` (ADR 0059); de Visma-hosts (API en inlog, live en sandbox) staan op de lijst in `ops/docker/web/egress.conf` en als alias in `ops/compose.yaml`.
- Het oude logboek komt niet mee (staat in de oude database en de back-ups).
- Versturen is niet atomair met Visma: een timeout na een geslaagde POST of een databasefout bij het opslaan kan in de volgende ronde een dubbele factuur in Visma geven. Bewust zo gelaten (de oude app deed hetzelfde); het logboek toont de fout. Een lege factuur-id van Visma wordt nooit opgeslagen (fout, volgende ronde opnieuw).
