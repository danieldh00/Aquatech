# ADR 0131: Inkoopverpakking op de regel van een inkooporder

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-13 · **Vult aan:** ADR 0035 (inkoop), ADR 0127 (prijslijst leverancier) · Melding: TAK-0030

## Context
Een leverancier levert een artikel vaak in een eigen verpakking (doos van 40, zak van 10). Het bestelvoorstel rekende al met die verpakkingen (`pack_plan`), maar de concept-inkooporder kreeg één regel per artikel met het totaal in stuks. De leverancier zag dus niet welke verpakking werd besteld en de prijs per verpakking ging verloren. De oude app maakte per verpakking een eigen regel.

## Besluit
Zoals in de oude app.
- **Opslag**: `purchase_order_lines.pack_name` (leeg = losse stuks) en `pack_qty` (inhoud in stuks, minstens 2), migratie 0278. De unieke index wordt (omgeving, order, artikel, verpakking): hetzelfde artikel mag in verschillende verpakkingen op één order staan, niet twee keer in dezelfde.
- **Aantal en prijs blijven per stuk** (basiseenheid). Ontvangen, voorraadlagen, kostprijs, backorders en de vergelijking met een factuur werken dus ongewijzigd. Een verpakking is alleen een beschrijving op de regel; `packCountUnits()` leidt het aantal verpakkingen af (alleen bij hele verpakkingen).
- **Bestelvoorstel** (`AutoProposals::linesOf`): per verpakking uit het voorstel één regel met aantal = verpakkingen × inhoud, prijs per stuk = verpakkingsprijs / inhoud (afgerond op centen) en het artikelnummer van de verpakking bij de leverancier; het losse deel wordt een gewone regel.
- **Handmatig**: `pack_name` + `pack_qty` in de invoer van een orderregel. Zonder artikelnummer of prijs vult de server die uit de verpakking bij de leverancier (`PurchasePrices::supplierPacks`).
- **Bestel-PDF**: een regel met verpakking toont het aantal verpakkingen, de verpakkingsnaam en de prijs per verpakking (prijs per stuk × inhoud), en in de omschrijving de inhoud.
- **Scherm**: de inkooporder toont de verpakking onder het artikel ("1 × doos van 40 st") en stuurt hem mee bij opslaan.

## Gevolgen
- Een verpakkingsprijs die niet deelbaar is door de inhoud wijkt na afronden per stuk hoogstens een halve cent per stuk af; het orderbedrag rekent altijd met de prijs per stuk.
- Een verpakking kiezen bij het handmatig toevoegen van een artikel kan nog niet in het scherm; regels met verpakking komen uit het bestelvoorstel of de API.
