# Beslissingsdossiers (ADR's)

Eén korte notitie per besluit, zodat een besluit niet opnieuw ter sprake komt. Een nieuw besluit krijgt een nummer uit het eigen blok (zie `docs/omzetting/migratienummers.md`); een vervallen besluit blijft staan met status *vervangen door NNNN*. Details van de uitvoering staan in `CLAUDE.md`.

<<<<<<< HEAD
De lijst staat bewust niet in dit bestand: een handmatig bijgehouden tabel gaf bij parallelle PR's steeds mergeconflicten.
Nieuwe ADR = alleen een nieuw bestand `NNNN-onderwerp.md` in deze map, dat de titel op de eerste regel heeft
(`# ADR NNNN: Titel`) en de status in de tweede alinea; dit bestand blijft ongewijzigd.

- Lijst met nummer en titel: `scripts/adr-index.sh`
- Status en datum: bovenaan elk bestand.
=======
| Nr | Besluit | Datum |
|---|---|---|
| 0001 | Geen Vue (gestopt en teruggedraaid); vervangen door 0010 | 2026-11-25 |
| 0002 | Alleen PostgreSQL, SQLite eruit | 2026-11-19 |
| 0003 | Geen stagingomgeving | 2026-11-25 |
| 0004 | Geen eigen boekhouding, CRM of HR | start project |
| 0005 | Elke tenant een eigen AI-sleutel | start project |
| 0006 | WooCommerce-koppeling is tijdelijk | 2026-11-26 |
| 0007 | Repository privé pas bij de VPS | 2026-11-30 |
| 0008 | Geen menselijke review (CODEOWNERS) en geen onwisbare back-up, voor nu | 2026-11-30 |
| 0009 | Geldrekenen op hele centen met één afrondingsregel | 2026-12-01 |
| 0010 | Omzetting naar Laravel-API en Vue-SPA, stap voor stap | 2026-12-12 |
| 0011 | Tenancy als tussenvorm: `tenant_id` en één organisatie | 2026-12-12 |
| 0012 | Brug tussen oud en nieuw: routering per pad, eigen schema, bevriezen per domein | 2026-12-12 |
| 0013 | Inloggen en tweestapsverificatie in de nieuwe stack | 2026-12-12 |
| 0014 | Vaste bouwregels voor de snelheid van de SPA | 2026-12-12 |
| 0015 | De webshop blijft voorlopig server-gerenderd | 2026-12-12 |
| 0016 | Rekenkernen: geld in PHP, planner in TypeScript | 2026-12-12 |
| 0017 | Wat wel en niet meegaat in de omzetting | 2026-12-12 |
| 0018 | Werkwijze tijdens de omzetting | 2026-12-12 |
| 0019 | Mail via Microsoft Graph | 2026-12-12 |
| 0020 | Rollen, rechten en gebruikersbeheer in de nieuwe stack | 2026-12-12 |
| 0021 | Live na golf 3, offertes en werk als nawerk | 2026-12-12 |
| 0022 | Klanten en debiteuren in de nieuwe stack | 2026-12-12 |
| 0023 | Leveranciers en artikelen in de nieuwe stack | 2026-12-12 |
| 0024 | Klanten afronden: bulk, Excel-import, privacy en BAG-adres | 2026-12-12 |
| 0025 | AI-koppeling: eigen OAuth 2.1-server, geen Passport | 2026-12-12 |
| 0030 | Voorraad en voorraadtelling in de nieuwe stack | 2026-12-12 |
| 0031 | PDF-documenten met een eigen kleine schrijver | 2026-12-12 |
| 0032 | Reserveren voor de webshop | 2026-12-12 |
| 0035 | Inkoop in de nieuwe stack | 2026-12-12 |
| 0036 | Inkoop overnemen uit de oude app | 2026-12-12 |
| 0037 | Voorraad overnemen uit de oude app | 2026-12-12 |
| 0041 | Afbeelding en PDF's bij artikelen | 2026-12-12 |
| 0042 | Artikelen in en uit Excel, en uit de oude database | 2026-12-12 |
| 0045 | Webshop-API: catalogus en prijsregels in de nieuwe stack | 2026-12-12 |
| 0046 | Webshop-API: bestellingen en online betalen in de nieuwe stack | 2026-12-12 |
| 0047 | Mailinstellingen in de app en overname uit de oude app | 2026-12-12 |
| 0048 | Shopaccounts, bestelmails en gastlimieten op de webshop-API | 2026-12-12 |
| 0049 | Oude webshopbestellingen overnemen | 2026-12-12 |
| 0050 | Facturen in de nieuwe stack | 2026-12-12 |
| 0051 | Visma eAccounting in de nieuwe stack | 2026-12-12 |
| 0052 | Creditfactuur bij een afgeronde webshopretour | 2026-12-12 |
| 0055 | Orderpick, zendingen en afboeken in de nieuwe stack | 2026-12-12 |
| 0056 | DPD-verzendlabels in de nieuwe stack | 2026-12-12 |
| 0057 | Retouren van webshopbestellingen in de nieuwe stack | 2026-12-12 |
| 0058 | Terugbetalen via Mollie in de nieuwe stack | 2026-12-12 |
| 0059 | Achtergrondrondes webshop: vervallen, verzendmail, labels opruimen; begrensde uitgang naar internet | 2026-12-12 |
| 0060 | De bestaande webshop op de webshop-API | 2026-12-12 |
| 0061 | De Node-shop praat met de webshop-API | 2026-12-12 |
| 0065 | MCP-server in de nieuwe stack; bestaande AI-koppelingen overnemen | 2026-12-12 |
| 0070 | Offertes in de nieuwe stack | 2026-12-12 |
| 0075 | Beregeningsplanner: plannen, rekenkern via Node, AI-koppeling eerst | 2026-12-12 |
| 0080 | Werkorders, uren en materiaal in de nieuwe stack | 2026-12-12 |
| 0081 | Planning, afspraaklink, foto's en Vandaag bij werkorders | 2026-12-12 |
| 0082 | Offline werken bij werkorders | 2026-12-12 |
| 0083 | Klantportaal (Mijn portaal) | 2026-12-12 |
| 0084 | Nacalculatie per werkorder | 2026-12-12 |
| 0085 | Alle instellingen, rollen en accounts uit de oude app overnemen (inloggen zoals voorheen) | 2026-12-12 |
| 0095 | Proefomgeving van de nieuwe stack naast de oude app | 2026-12-12 |
| 0118 | Meetcorpus van de planherkenning | 2026-12-12 |
| 0119 | KPI's op het dashboard van beheerders | 2026-12-12 |
>>>>>>> cdb7965 (Dashboard-KPI's en meetcorpus van de planner overnemen)
