# Inkoopverpakking op de orderregel (TAK-0030, rest)

- Gedaan: migratie 0278 (`pack_name`, `pack_qty`, unieke index met verpakking), bestelvoorstel maakt per verpakking een regel (prijs per stuk), handmatige invoer met verpakking (terugval op artikelnummer en prijs van de verpakking bij de leverancier), bestel-PDF per verpakking, oude-import neemt verpakking mee, scherm toont de verpakking en biedt bij handmatig toevoegen de verpakkingen van de leverancier aan (`GET /api/purchasing/suppliers/{supplier}/packs`). ADR 0131.
- Factuur in verpakkingen: `InvoiceComparison` rekent een factuurregel die in verpakkingen telt (eenheid = naam van de verpakking, of aantal × stuks per verpakking = geboekt) om naar stuks en stukprijs (afgerond op een cent); `document_pack` toont wat er op de factuur stond.
- Open: vaste koppeling voorraadlaag → orderregel (nu verdeeld op prijs en aantal, zie `InvoicePrices::assignLayers`).
