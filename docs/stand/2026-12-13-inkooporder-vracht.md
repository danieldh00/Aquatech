# Stand 2026-12-13: Inkooporder-detail, vracht

- Nieuw blok "Vracht in de kostprijs" op het inkooporder-detail (alleen na (deels) ontvangen): samenvatting (bedrag, bron, bonbedrag) en het boeken van een vrachtfactuur (bedrag, vervoerder, nummer, datum). De backend (ADR 0120) leverde dit al; alleen het scherm ontbrak.
- PDF en mail naar de leverancier staan al in het blok "Leverancier" (TAK-0022).
- Nog open t.o.v. oud: "Vrachtfactuur inlezen" en "Factuur inlezen/vergelijken" (AI-lezer voor facturen, backend `read-invoice`/`apply-invoice` bestaat in de nieuwe stack niet), documentenlijst per order, "Excel voor de leverancier", "Inlezen uit document" in de orderlijst (de ordercreatie kent al "Document inlezen (PDF)").
