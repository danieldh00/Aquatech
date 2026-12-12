# 0036 Inkoop overnemen uit de oude app

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0035, ADR 0047

## Context
De oude app heeft inkooporders, bestelvoorstellen, prijslijsten en lijstprijzen per leverancier. De eigenaar voert bij de overstap geen servercommando's uit (ADR 0021).

## Besluit
`php artisan inkoop:import-oud [--dry-run] [--auto] [--organisatie=]` (`Purchasing\LegacyPurchasingImport`, leest via `LegacySchema`):
- **Overgenomen:** inkooporders met regels (status, herkomst, verwachte datum, leveranciersreferentie, bedragen in hele centen), de artikelen die uit de voorstellen zijn gehaald, de geschiedenis van toegepaste prijslijsten en de laatste lijstprijs per artikel en leverancier (`supplier_prices`, zodat de volgende lijst een met de hand gewijzigde prijs herkent).
- **Niet overgenomen:** automatische voorstellen (concept met herkomst `voorstel`): die bouwt de app opnieuw uit de voorraad. Klantorder-herkomst wordt `handmatig` (de koppeling met de webbestelling kent de nieuwe stack nog niet). Vracht op lagen en toekomstige prijswijzigingen alleen geteld. De kolomkeuze van eerdere prijslijsten is niet bekend; de geschiedenis begint met een lege keuze.
- **Idempotent:** id's blijven gelijk; wat al bestaat blijft ongemoeid (nooit overschrijven). Een regel met een onbekend artikel, een dubbele of lege regel, een order van een onbekende leverancier of met een bezet nummer wordt overgeslagen en geteld. Een order zonder overgebleven regels komt niet mee.
- **Eerste start:** `--auto` draait één keer (instelling `purchasingImport`), pas als artikelen en leveranciers er zijn, en stopt de start nooit. Zie `docs/omzetting/cutover.md`.
- Geen migratie: de tabellen bestaan (migratie 0270-0272).

## Reden
Open inkooporders moeten na de overstap ontvangen kunnen worden, en prijslijsten moeten hun geschiedenis houden. Voorstellen overnemen is zinloos: ze zijn afgeleid.

## Gevolg
Volgorde: leveranciers en artikelen, daarna voorraad en inkoop, daarna bestellingen.
