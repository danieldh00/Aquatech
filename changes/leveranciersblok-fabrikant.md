---
titel: Leveranciersblok met productnaam, notitie en inkoopverpakkingen
bump: minor
---

## Nieuws
- [voorraad] Het blok Leveranciers bij een artikel past nu op het scherm zonder schuifbalk. Per leverancier staat er een tweede regel met de productnaam bij de fabrikant, Bestellen per en een notitie voor de fabrikant.
- [voorraad] Levert een fabrikant hetzelfde product in meer verpakkingen (zak, doos), voeg ze toe met + Inkoopverpakking. Het bestelvoorstel kiest dan de goedkoopste combinatie, bijvoorbeeld 60 stuks = 1 doos van 40 + 2 zakken van 10, als aparte regels op de inkooporder.
- [voorraad] De inkooporder (PDF en mail) toont de productnaam en notitie voor de fabrikant en komt in het Engels (of Duits) bij een leverancier die dat als taal heeft of buiten Nederland zit, met vertaalde eenheden zoals st. = pcs en doos = box.

## Changelog
Melding: TAK-0030. Migratie 125: `item_suppliers.supplier_product_name|supplier_note`, tabel `item_supplier_packs` (per artikel en leverancier: naam, stuks, artikelnummer, prijs per verpakking) en op `purchase_order_lines` `supplier_product_name`, `supplier_note`, `pack_name`, `pack_qty` (qty blijft in stuks, prijs per stuk). `artikelen/pack-plan.js` (`planPacks`: goedkoopste combinatie die het aantal dekt) wordt gebruikt door `fromProposal` en `autoPropose` (`expandPacks`). `sanitizeOrder` laat een artikel meer dan eens toe met verschillende `packName`. `artikelen/purchase-order-text.js`: teksten en eenheden per taal (nl, en, de); `orderLanguage` geeft Engels bij taal Engels of bij Nederlands met een land buiten Nederland (taal Nederlands is de standaard, dus een buitenlandse leverancier die expliciet Nederlands wil krijgt ook Engels). PDF en mailtekst volgen de taal; een eigen mailtekst uit Mail-opmaak geldt alleen voor Nederlands. `setForItem` laat de nieuwe velden staan als de aanroeper ze niet meestuurt (prijslijst, bulk). Verpakkingen worden mee verwijderd en teruggezet met het artikel.
