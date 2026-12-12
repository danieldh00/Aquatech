# Migratienummers per domein

Migraties van de nieuwe stack zijn positioneel genummerd (`0001_...`). Omdat er meerdere threads tegelijk bouwen, heeft elk domein vooraf een eigen blok. Zo botsen twee PR's nooit op hetzelfde nummer en hoeft niemand te wachten op de merge van een ander.

## Regels
- Neem het eerstvolgende vrije nummer **binnen het blok van je domein**. Wat al gebruikt is zie je aan `backend/database/migrations/`; dit bestand wordt daarom niet per PR bijgewerkt (geen mergeconflicten).
- Nummers hoeven niet aaneengesloten te zijn; ze moeten wel uniek zijn (`MigrationNumberingTest`).
- Er is geen markerfile met het hoogste nummer meer (die gaf een conflict bij elke migratie-PR); `MigrationNumberingTest` controleert de nummers uit de map.
- Een migratie verwijst alleen naar tabellen uit een lager blok, of uit het eigen blok. Heeft een domein een tabel uit een hoger blok nodig, dan komt de foreign key in het hogere blok.
- Blok vol: reserveer onderaan een vervolgblok in de reeks 2000 en hoger.

## Blokken

<<<<<<< HEAD
| Blok | Golf | Domein |
|---|---|---|
| 0001-0019 | 0 | Fundament (gebruikers, cache, jobs, 2FA, auditlog) |
| 0020-0049 | 1 | Rollen, rechten, gebruikersbeheer, uitnodigingen |
| 0050-0069 | 1 | Instellingen, modules, kleurthema, documentopmaak |
| 0070-0089 | 1 | Nieuws |
| 0090-0109 | 1 | AI-koppeling: inloggen voor de koppeling, MCP-server |
| 0110-0139 | 1-2 | Klanten en debiteuren |
| 0140-0159 | 2 | Leveranciers |
| 0160-0229 | 2 | Artikelen (groepen, codes, verpakkingen, afbeeldingen, documenten, prijsfactor) |
| 0230-0269 | 2 | Voorraad (mutaties, reserveringen, lagen, kostprijs, vracht) |
| 0270-0299 | 2 | Inkoop (inkooporders, voorstellen, prijslijsten) |
| 0300-0319 | 2 | Voorraadtelling |
| 0320-0349 | 3 | Offertes |
| 0350-0389 | 3 | Werkorders, planning, uren en materiaal, foto's |
| 0390-0409 | 3 | Meldingen en seizoensherinneringen |
| 0410-0449 | 3 | Facturen, betalingen, Visma |
| 0450-0469 | 3 | Klantportaal |
| 0470-0519 | 4 | Webshop: bestellingen, betalingen, retouren, verzending |
| 0520-0539 | 4 | Orderpick en goederenontvangst |
| 0540-0569 | 4 | Webshop: inhoud, menu, kortingen, rapportage |
| 0570-0599 | 4 | Beregeningsplanner (plannen, historie, sproeiers, herkenning) |
| 0600-0619 | 4 | Beheer: bewaking, back-ups, servertaken |
| 0620-0639 | laat | Offline, AI-rondes artikelen |
| 0900-0999 | per golf | Import uit de oude database (hulptabellen) |
=======
| Blok | Golf | Domein | Gebruikt |
|---|---|---|---|
| 0001-0019 | 0 | Fundament (gebruikers, cache, jobs, 2FA, auditlog) | 0001-0006 |
| 0020-0049 | 1 | Rollen, rechten, gebruikersbeheer, uitnodigingen | 0020-0022 |
| 0050-0069 | 1 | Instellingen, modules, kleurthema, documentopmaak | 0050 |
| 0070-0089 | 1 | Nieuws | 0070-0071 |
| 0090-0109 | 1 | AI-koppeling: inloggen voor de koppeling, MCP-server | 0090-0091 |
| 0110-0139 | 1-2 | Klanten en debiteuren | 0110-0111 |
| 0140-0159 | 2 | Leveranciers | 0140 |
| 0160-0229 | 2 | Artikelen (groepen, codes, verpakkingen, afbeeldingen, documenten, prijsfactor) | 0160-0163 |
| 0230-0269 | 2 | Voorraad (mutaties, reserveringen, lagen, kostprijs, vracht) | 0230-0231 |
| 0270-0299 | 2 | Inkoop (inkooporders, voorstellen, prijslijsten) | 0270-0272 |
| 0300-0319 | 2 | Voorraadtelling | 0300 |
| 0320-0349 | 3 | Offertes | 0320 |
| 0350-0389 | 3 | Werkorders, planning, uren en materiaal, foto's | 0350-0352 |
| 0390-0409 | 3 | Meldingen en seizoensherinneringen | |
| 0410-0449 | 3 | Facturen, betalingen, Visma | 0410, 0411, 0420 |
| 0450-0469 | 3 | Klantportaal | |
| 0470-0519 | 4 | Webshop: bestellingen, betalingen, retouren, verzending | 0470-0475, 0480-0481 |
| 0520-0539 | 4 | Orderpick en goederenontvangst | 0520-0521 |
| 0540-0569 | 4 | Webshop: inhoud, menu, kortingen, rapportage | 0540-0541 |
| 0570-0599 | 4 | Beregeningsplanner (plannen, historie, sproeiers, herkenning) | 0570-0575 |
| 0600-0619 | 4 | Beheer: bewaking, back-ups, servertaken | |
| 0620-0639 | laat | Offline, AI-rondes artikelen | |
| 0900-0999 | per golf | Import uit de oude database (hulptabellen) | |
>>>>>>> cdb7965 (Dashboard-KPI's en meetcorpus van de planner overnemen)

## ADR-nummers

ADR's krijgen tijdens de omzetting ook een vast blok per thread, zodat parallelle threads niet hetzelfde nummer pakken.
Zelfde regels als bij migraties: alleen nummers uit het eigen blok, gaten mogen, nooit "het volgende vrije" nemen.
`docs/adr/README.md` bevat geen lijst meer; een nieuwe ADR is alleen een nieuw bestand (lijst: `scripts/adr-index.sh`). Pas nooit je eigen nummer aan om een conflict op te lossen.

<<<<<<< HEAD
| Blok | Thread |
|---|---|
| 0010-0021 | Fundament en golf 1 (al uitgegeven) |
| 0022 | Klanten en debiteuren |
| 0023 | Leveranciers en artikelen |
| 0024 | Klanten-rest |
| 0025-0029 | Golf 1 (instellingen, zijbalk, AI-koppeling) |
| 0030-0034 | Voorraad en telling |
| 0035-0039 | Inkoop |
| 0040-0044 | Artikelen-rest (import/export) |
| 0045-0049 | Webshop-API |
| 0050-0054 | Facturen en Visma |
| 0055-0059 | Orderpick en verzenden; retour en terugbetalen |
| 0065-0069 | MCP-server (AI-koppeling, tools) |
| 0070-0074 | Offertes |
| 0075-0079 | Beregeningsplanner |
| 0080-0084 | Werkorders en uren |
| 0085-0089 | Alle instellingen uit de oude app overnemen |
| 0090-0094 | Webshop-restpunten vóór de overstap |
| 0095-0099 | Proefomgeving naast de oude app |
<<<<<<< HEAD
| 0100-0104 | Meldingen, installatiedossier en seizoensherinneringen (portaal) |
=======
>>>>>>> 9f2eaa6 (Vracht in de kostprijs naar de nieuwe stack (ADR 0120))
| 0110-0124 | Laatste restschermen |
| 0060 en hoger | Nieuwe threads: blok van 5 reserveren in dezelfde PR als de eerste ADR |
=======
| Blok | Thread | Gebruikt |
|---|---|---|
| 0010-0021 | Fundament en golf 1 (al uitgegeven) | 0010-0021 |
| 0022 | Klanten en debiteuren | 0022 |
| 0023 | Leveranciers en artikelen | 0023 |
| 0024 | Klanten-rest | 0024 |
| 0025-0029 | Golf 1 (instellingen, zijbalk, AI-koppeling) | 0025 |
| 0030-0034 | Voorraad en telling | |
| 0035-0039 | Inkoop | |
| 0040-0044 | Artikelen-rest (import/export) | |
| 0045-0049 | Webshop-API | 0045, 0047, 0048, 0049 |
| 0050-0054 | Facturen en Visma | 0050-0052 |
| 0055-0059 | Orderpick en verzenden; retour en terugbetalen | 0055-0059 |
| 0065-0069 | MCP-server (AI-koppeling, tools) | 0065 |
| 0070-0074 | Offertes | 0070 |
| 0075-0079 | Beregeningsplanner | 0075-0078 |
| 0080-0084 | Werkorders en uren | 0080-0084 |
| 0085-0089 | Alle instellingen uit de oude app overnemen | 0085 |
| 0095-0099 | Proefomgeving naast de oude app | 0095 |
| 0110-0119 | Laatste restschermen | 0118, 0119 |
| 0060 en hoger | Nieuwe threads: blok van 5 reserveren in dezelfde PR als de eerste ADR | |

`laatste-migratie.txt` bij een conflict: altijd de hoogste waarde van beide kanten.
>>>>>>> cdb7965 (Dashboard-KPI's en meetcorpus van de planner overnemen)
