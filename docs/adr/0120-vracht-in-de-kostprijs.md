# ADR 0120: Vracht in de kostprijs

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0023 (artikelen), de FIFO-lagen van Voorraad, ADR 0035-0039 (inkoop)

## Context
De oude app telde vracht op bij de inkoopprijs per FIFO-laag (TAK-0018, TAK-0020): een schatting bij ontvangst, een vrachtfactuur die de schatting vervangt, regels per artikel, artikelgroep en categorie. De nieuwe stack had de lagen al, maar zonder vracht.

## Besluit
- **Vracht is een totaal per laag** (`stock_layers.freight_cents`, centen over het hele ontvangen aantal, bron `geschat|handmatig|factuur`). Het deel dat bij de resterende voorraad hoort is `round(F × rest / ontvangen)`; een afboeking krijgt het verschil vóór en na, zodat alle afboekingen samen exact F zijn (geen afrondingsdrift). De kostregel bewaart de vracht apart (`stock_cost_entries.freight_cents`).
- **Kostprijs = inkoopprijs + vracht**, bij afboeken, in de voorraadwaarde (KPI en per artikel) en in de gemiddelden. Een laag met onbekende inkoopprijs blijft onbekend: vracht alleen maakt geen prijs.
- **Eén plek wijzigt laagvracht**: `CostLayers::setFreight`. Een nieuwe ontvangst krijgt een schatting van de vorige laag van het artikel met vracht (per stuk).
- **Regels** (`freight_rules`): percentage van de inkoopwaarde of een aantal per vrachteenheid (laadmeters uit de instelling). Volgorde artikel > artikelgroep > categorie > hoofdcategorie > standaardpercentage (instelling `freight_settings`, standaard 3%). Per eenheid zonder aantal of bekende eenheid valt terug op het standaardpercentage, met een waarschuwing.
- **Verdelen** (`FreightAllocation`, centen, exact): eerst de percentage-regels, de rest naar laadmeters; zonder eenheidsregels of als de percentages het bedrag overschrijden alles naar inkoopwaarde (zonder waarde naar aantal). Het afrondingsverschil gaat naar het grootste deel.
- **Vrachtfactuur** (`freight_invoices` + `freight_invoice_layers`, uniek per vervoerder + factuurnummer): op gekozen ontvangsten (scherm Inkoop > Vracht) of op alles wat een inkooporder ontving (`POST /api/purchasing/orders/{id}/freight-invoices`). Wat al verkocht is houdt zijn kostprijs. Vracht op de ontvangstbon gaat met bron `handmatig` naar de lagen van die bon. Verkoopprijzen volgen vracht niet automatisch.
- **Rechten**: lezen en boeken `voorraad`, de instelling opslaan `beheer`; boeken en verdelen 30 per minuut.
- **Overname**: `voorraad:import-oud` neemt de instelling `freightSettings` (via ParkedSettings), de regels, de vracht per laag en de vrachtfacturen mee; de inkoopimport neemt de vracht op de bon mee. `freightSettings` staat in de instellingenkaart als *elders* (stap Voorraad).

## Niet in deze stap
Het PDF-document bij de bon en het inlezen van een vrachtfactuur met AI (TAK-0021).
