---
titel: Inkoopverpakking op de regel van een inkooporder
---

## Nieuws
- [voorraad] Bestelt het bestelvoorstel in dozen of zakken van de leverancier, dan staat elke verpakking nu als eigen regel op de inkooporder ("1 × doos van 40 st"), met het artikelnummer van die verpakking. De bestelbon voor de leverancier toont het aantal verpakkingen en de prijs per verpakking. Voeg je zelf een artikel toe, dan kies je meteen *Los* of een verpakking van de leverancier. Voorraad en kostprijs blijven per stuk.

## Changelog
- Nieuwe stack, Melding: TAK-0030 (ADR 0131, migratie 0278): `purchase_order_lines.pack_name|pack_qty`, unieke index per artikel en verpakking; `AutoProposals::linesOf` maakt per verpakking een regel (prijs per stuk), `PurchaseOrders` neemt `pack_name`/`pack_qty` aan en vult artikelnummer en prijs uit `PurchasePrices::supplierPacks`; `OrderData` geeft `pack` {name, qty, count}; bestel-PDF per verpakking; oude import neemt verpakkingen mee; `GET /api/purchasing/suppliers/{supplier}/packs` voor de keuze in het scherm. Reviewpunten ADR 0130: factuurregel koppelt per artikel aan de regel met hetzelfde aantal, niet-ontvangen regels tellen niet als ontbrekend, artikelrij vergrendeld vóór de controle op nieuwste ontvangst, `changed` telt alleen echte wijzigingen.
