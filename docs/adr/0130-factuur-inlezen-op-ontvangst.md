# ADR 0130: Latere factuur inlezen op een ontvangen inkooporder

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-13 · **Vult aan:** ADR 0035 (inkoop), ADR 0120 (vracht in de kostprijs) · Melding: TAK-0021

## Context
Bij sommige leveranciers komt de factuur pas na de levering. De voorraad is dan al ingeboekt op de orderbevestiging of proforma. De oude app kon zo'n factuur op de ontvangstbon inlezen (`read-invoice`), de afwijkingen per regel tonen en na bevestigen de prijzen doorzetten (`apply-invoice`, `stock.reviseLayerCost`). De nieuwe stack kon alleen een document inlezen voor een nieuwe ontvangst.

## Besluit
Zoals in de oude app.
- **Inlezen**: `POST /api/purchasing/orders/{order}/invoice/read` (zware groep, 10 per minuut, recht `voorraad`), alleen bij status ontvangen of deels ontvangen (anders 409 `not_received`). Het lezen zelf (AI aan, sleutel, dagplafond, terugleggen bij een fout van de dienst) staat in `SupplierDocumentReading` en wordt gedeeld met het inlezen voor een nieuwe ontvangst. De koppeling gebruikt de leverancier van de order (`OrderDocumentMatcher::match($answer, $supplierId)`), met dezelfde regels: alleen zeker op leveranciersnummer, code, oud nummer of EAN; een omschrijving is een voorstel.
- **Vergelijken** (`InvoiceComparison`, schrijft niets): per orderregel geboekt en gefactureerd aantal en prijs met het verschil; daarnaast regels met een artikel dat niet op de order staat, regels zonder artikel en orderregels die niet op de factuur staan, en de vracht van de factuur tegen de geboekte vracht.
- **Doorzetten**: `POST /api/purchasing/orders/{order}/invoice/apply` met per regel de bevestigde prijs in centen per eenheid (`InvoicePrices`, één transactie): de prijs op de orderregel, de inkoopprijs van de ontvangen lagen van die order (`CostLayers::reviseUnitCost`: wat al is afgeboekt houdt zijn kostprijs, alleen de rest van de laag volgt) en, als dit de nieuwste ontvangst van het artikel is en de leverancier geen back-up is, de inkoopprijs van het artikel (verkoopprijs volgt bij prijsmodus factor). Het factuurnummer wordt de leveranciersreferentie als die leeg was. Audit `purchasing.invoice_prices_applied`.
- **Aantallen** veranderen hier nooit: een verschil corrigeer je met een telling of mutatie. Vracht ook niet: een afwijkende vracht boek je als vrachtfactuur op de order (ADR 0120).
- **Scherm**: kaart *Factuur inlezen* op een ontvangen inkooporder (`OrderInvoiceCard`). Alleen prijsverschillen van zekere koppelingen staan vooraf aangevinkt; de prijs is per regel aan te passen.

## Gevolgen
- Het ingelezen factuurbestand wordt (nog) niet bij de bon bewaard; het bewaren van documenten bij de ontvangstbon loopt apart.
- Een factuur met verpakkingsprijzen (doos van 40) moet als prijs per stuk worden bevestigd; dat volgt met de inkoopverpakkingen op orderregels (TAK-0030).
