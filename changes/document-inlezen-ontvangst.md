---
titel: Document inlezen bij een ontvangst
---

## Nieuws
- [voorraad] Bij Inkoop > Inkooporders kun je een PDF van de leverancier (orderbevestiging, proforma of factuur) inlezen, ook door hem op het scherm neer te zetten. Leverancier, nummer, regels met aantal en prijs na korting en de vrachtkosten worden ingevuld; jij controleert en boekt zelf. Artikelen worden alleen automatisch gekoppeld op artikelnummer, code, EAN of oud nummer; een omschrijving is altijd een voorstel dat je bevestigt.
- [voorraad] Het document wordt bij de ontvangstbon bewaard en is daar te openen. Komt de factuur later, dan lees je hem in op de bon: je ziet de afwijkingen in prijs en aantal en na bevestigen worden inkoopprijs en kostprijs bijgewerkt. Ook een vrachtfactuur (PDF) kun je inlezen voor het bedrag.

## Changelog
Document inlezen bij ontvangst (TAK-0021, migratie 120 `purchase_order_documents`): de lezer (`order-reader.js`) geeft nu ook `ean` per regel, `freightAmount` en documentsoort proforma, met de netto prijs na korting, en leest met `kind: 'freight'` een vrachtfactuur (vervoerder, nummer, datum, bedrag). `order-matching.js` koppelt zeker op leveranciersnummer, code, EAN en oud nummer/fabrikantcode (`stock.aliasMap`), een exacte omschrijving is voortaan alleen een voorstel (`sure` false). Nieuw `artikelen/order-documents.js`: PDF's bij een order (gecontroleerd met `inspectSlip`, versleuteld, `/api/purchase-orders/:id/documents`). `POST /api/purchase-orders/:id/read-invoice` vergelijkt een factuur met de bon (schrijft niets), `POST /api/purchase-orders/:id/apply-invoice` zet bevestigde prijzen door op de orderregel, de ontvangen lagen (`stock.reviseLayerCost`: verkocht houdt zijn kostprijs) en de inkoopprijs van het artikel (alleen bij de nieuwste ontvangst). Testdata met een document bij de ontvangstbon.
