# Stand: leveranciersblok per artikel (2026-12-12)

Gedaan (Melding: TAK-0030, gelijk aan de oude stack uit PR 721):
- Migratie 0165: `supplier_product_name` en `supplier_note` op `article_suppliers`, tabel `article_supplier_packs` (naam, stuks, artikelnummer, prijs per verpakking).
- API en scherm: het blok Leveranciers bewaart productnaam, notitie en tot 5 inkoopverpakkingen per leverancier.

Volgt (bewust nog niet): de goedkoopste combinatie van verpakkingen in het bestelvoorstel en de inkooporder in het Engels/Duits. De nieuwe stack heeft nog geen inkooporder-PDF of -mail; die komt met de inkoopmail-PR en neemt de taalregel mee (Engels bij taal Engels of een land buiten Nederland).
Oude gegevens: de velden bestaan pas sinds vandaag in de oude stack; de legacy-import neemt ze mee zodra daar waarden in staan.
