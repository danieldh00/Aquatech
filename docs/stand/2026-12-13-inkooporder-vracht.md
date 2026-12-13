# Stand 2026-12-13: Inkooporder-detail, vracht

- Nieuw blok "Vracht in de kostprijs" op het inkooporder-detail (alleen na (deels) ontvangen): samenvatting (bedrag, bron, bonbedrag) en het boeken van een vrachtfactuur (bedrag, vervoerder, nummer, datum). De backend (ADR 0120) leverde dit al; alleen het scherm ontbrak.
- PDF en mail naar de leverancier staan al in het blok "Leverancier" (TAK-0022).
- Ook: "Excel voor de leverancier" (`GET /api/purchasing/orders/{id}/excel`, knop in het blok Leverancier). Het bewaarde document bij de order (één per order, vervangbaar) staat al in Gegevens; de oude documentenlijst met meerdere soorten volgt met de factuurlezer.
- Nog open: factuur inlezen en vergelijken met afwijkingen per regel (hergebruik PR 745, TAK-0021, plus AI-uitlezing met de sleutel van de tenant); "Inlezen uit document" in de orderlijst.
- Ook: "Vrachtfactuur inlezen (PDF)" (`POST /api/purchasing/orders/{id}/freight-invoice/read`, AI met de sleutel van de organisatie, vult alleen het formulier). Factuur inlezen op een ontvangst zelf kwam met PR 745.
