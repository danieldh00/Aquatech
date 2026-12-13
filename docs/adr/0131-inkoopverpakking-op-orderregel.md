# ADR 0131: Inkoopverpakking op de regel van een inkooporder

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-13 · **Vult aan:** ADR 0035 (inkoop), ADR 0127 (prijslijst leverancier) · Melding: TAK-0030

## Context
Een leverancier levert een artikel vaak in een eigen verpakking (doos van 40, zak van 10). Het bestelvoorstel rekende al met die verpakkingen (`pack_plan`), maar de concept-inkooporder kreeg één regel per artikel met het totaal in stuks. De leverancier zag dus niet welke verpakking werd besteld en de prijs per verpakking ging verloren. De oude app maakte per verpakking een eigen regel.

## Besluit
Zoals in de oude app.
- **Opslag**: `purchase_order_lines.pack_name` (leeg = losse stuks) en `pack_qty` (inhoud in stuks, minstens 2), migratie 0278. De unieke index wordt (omgeving, order, artikel, verpakkingsnaam, inhoud) met `NULLS NOT DISTINCT`: hetzelfde artikel mag in verschillende verpakkingen op één order staan, niet twee keer in dezelfde. De inhoud hoort bij de sleutel omdat verpakkingsnamen per leveranciersartikel niet uniek zijn (doos van 10 en doos van 40).
- **Aantal en prijs blijven per stuk** (basiseenheid). Ontvangen, voorraadlagen, kostprijs, backorders en de vergelijking met een factuur werken dus ongewijzigd. Een verpakking is alleen een beschrijving op de regel; `packCountUnits()` leidt het aantal verpakkingen af (alleen bij hele verpakkingen).
- **Bestelvoorstel** (`AutoProposals::linesOf`): per verpakking uit het voorstel één regel met aantal = verpakkingen × inhoud, prijs per stuk = verpakkingsprijs / inhoud (afgerond op centen) en het artikelnummer van de verpakking bij de leverancier; het losse deel wordt een gewone regel.
- **Handmatig**: `pack_name` + `pack_qty` in de invoer van een orderregel. Zonder artikelnummer of prijs vult de server die uit de verpakking bij de leverancier (`PurchasePrices::supplierPacks`).
- **Bestel-PDF**: een regel met verpakking toont het aantal verpakkingen, de verpakkingsnaam en de prijs per verpakking (prijs per stuk × inhoud), en in de omschrijving de inhoud.
- **Scherm**: de inkooporder toont de verpakking onder het artikel ("1 × doos van 40 st") en stuurt hem mee bij opslaan. Bij een met de hand toegevoegd artikel staat een keuze *Los* of een verpakking van de gekozen leverancier (`GET /api/purchasing/suppliers/{supplier}/packs?article_id=`); bij een verpakking begint het aantal op één verpakking en vult de server artikelnummer en prijs per stuk in.
- **Factuur inlezen** (ADR 0130): staat een artikel in meer verpakkingen op de order, dan koppelt een factuurregel aan de regel met hetzelfde leveranciersnummer, anders aan die met hetzelfde aantal; is dat niet eenduidig, dan geldt de koppeling als voorstel (niet vooraf aangevinkt) en volgen bij doorzetten alleen de lagen die tegen de oude prijs van die regel geboekt zijn (een laag kent zijn orderregel niet).

## Gevolgen
- Een verpakkingsprijs die niet deelbaar is door de inhoud wijkt na afronden per stuk hoogstens een halve cent per stuk af; het orderbedrag rekent altijd met de prijs per stuk.
- Bij factuur doorzetten worden de lagen van een artikel met meer regels verdeeld op de prijs waartegen ze geboekt zijn (een laag kent zijn orderregel niet). Een regel met een eigen prijs krijgt alle lagen tegen die prijs. Delen regels een prijs, dan zijn ze alleen te onderscheiden als elke regel in één keer is ontvangen met een aantal dat geen andere regel heeft; anders weigert de server een prijswijziging op die regels (409 `layers_unclear`) in plaats van te gokken. Een vaste koppeling laag → orderregel kan dit later oplossen.

## Aanvulling: factuur in verpakkingen

Een leveranciersfactuur kan een verpakkingsregel in verpakkingen tellen (1 doos à € 38,00) terwijl de order in stuks staat (40 stuks à € 0,95). Bij het inlezen (`InvoiceComparison`) geldt een factuurregel als "in verpakkingen" als de eenheid op de factuur de naam van de verpakking is, of als aantal × stuks per verpakking precies het geboekte aantal is (en het aantal zelf niet). Dan worden aantal en prijs omgerekend naar stuks en stukprijs (prijs gedeeld door stuks per verpakking, afgerond op een hele cent). Het veld `document_pack` laat zien wat er op de factuur stond; het scherm toont dat onder het aantal. Doorzetten blijft per stuk, zoals de order. Een gewone regel (zonder verpakking) wordt nooit omgerekend.
