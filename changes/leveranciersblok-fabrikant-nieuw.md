---
titel: Leveranciersblok met productnaam, notitie en inkoopverpakkingen
---

## Nieuws
- [voorraad] Het blok Leveranciers bij een artikel heeft per leverancier de productnaam bij de fabrikant en een notitie voor de fabrikant.
- [voorraad] Levert een fabrikant hetzelfde product in meer verpakkingen (zak, doos), voeg ze toe met + Inkoopverpakking, met inhoud, artikelnummer en prijs per verpakking.

## Changelog
Nieuwe stack: migratie 0165 (`article_suppliers.supplier_product_name|supplier_note`, tabel `article_supplier_packs`), `PUT /api/articles/{id}/suppliers` neemt `supplier_product_name`, `supplier_note` en `packs` aan. Melding: TAK-0030. Nog niet: bestelvoorstel dat de goedkoopste verpakkingscombinatie kiest en de inkooporder-PDF/mail in de taal van de leverancier.
