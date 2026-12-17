# ADR 0152: Verzendklassen

**Status:** geldig · **Datum:** 2026-12-16 · **Vult aan:** ADR 0123 (verzenden in Beheer), ADR 0093 (levermethodes)

## Context
Melding TAK-0080: de webshop kan nu alleen per verzendmethode, land en gewicht rekenen. Een doos, een pallet en lengtetransport moeten verschillende verzendkosten krijgen, met een drempel voor gratis verzenden per klanttype, een regel voor de Waddeneilanden en een automatische verzendregel op offertes en handmatige bestellingen.

## Besluit
- **Eigen tabel** `shipping_classes` per organisatie: naam, volgorde (`sort` = gewicht), tarief excl. btw, drempel gratis verzenden per klanttype (particulier, zakelijk, groothandel; leeg = nooit gratis), `pickup_only` en de eilandregel (`normaal`, `toeslag` met bedrag, `niet`). Geen instelling-JSON: artikelen en categorieën verwijzen met een foreign key (`nullOnDelete`).
- **Waar de klasse vandaan komt**: eigen klasse op het artikel, anders die van de artikelgroep, anders de standaard van de categorie of een categorie erboven. Per verpakking een eigen klasse op het artikel als jsonb-map code → klasse (de verpakkingenlijst wordt bij elke opslag vervangen, dus geen kolom op `article_packagings`; zelfde reden als `shipping_specs`). Een aantalgrens per artikel (vanaf aantal → klasse) telt het totaal van dat artikel over alle regels in basiseenheden. De klasse van een regel is de zwaarste van verpakking, artikel en aantalgrens.
- **Rekenen** (`ClassShipping`, puur): de zwaarste klasse van de winkelwagen geeft tarief en drempel, één keer. Drempel tegen het subtotaal na korting, excl. btw en verzendkosten. Alleen afhalen in de wagen = bezorgen niet mogelijk. Op een eiland (postcodelijst `shippingIslands`, aanpasbaar) blokkeert een klasse met `niet` het bezorgen; anders komt de hoogste toeslag één keer erbij, ook als verzenden gratis is. Afhalen is altijd gratis.
- **Groothandel** = `Buyer::wholesale` (prijsgroep die met Groothandel begint, ADR 0150, of de groothandelsvlag); die drempel geldt in plaats van zakelijk.
- **Eén systeem**: de klassen staan op het bestaande scherm Beheer > Webshop > Verzenden (geen nieuw scherm of menu-item; de hoofdbundel zit aan zijn grens). Ze gelden alleen voor bezorgen in Nederland; zonder klasse in de wagen, of buiten Nederland, blijven de tarieven per methode en land van ADR 0123 gelden.
- **Startset**: de eerste keer dat de lijst wordt geopend, komt de startset uit de melding met voorbeeldbedragen; een leeggemaakte lijst blijft leeg (`shippingClassesSeeded`).

## Gevolgen
- Deel 1 (deze ADR): beheer, toewijzing en de rekenkern. Volgt: winkelwagen en afrekenen (de API rekent, de shop toont), verzendregel op offertes en handmatige bestellingen, bulk bewerken en Excel.
- Een klasse verwijderen maakt verwijzingen leeg (artikel, aantalgrens, verpakking, categorie); het artikel volgt dan weer zijn categorie.

## Aanvulling 2026-12-17 (TAK-0153)
A class can have limits (weight, girth, length). Without a class by hand an article or packaging is automatic by default: the first class from the top whose limits fit its shipping data (TAK-0035), worked out on every request instead of stored, so nothing has to be recalculated. Missing data falls back to group/category and is flagged.
