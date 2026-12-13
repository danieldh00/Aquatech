---
titel: Leveranciersdocument inlezen bij ontvangst zonder order
---

## Nieuws
- [voorraad] Bij Ontvangst zonder order kun je een PDF van de leverancier inlezen (orderbevestiging, proforma of factuur). Leverancier, nummer, regels met prijs na korting en vracht worden ingevuld; jij controleert en boekt. Artikelen koppel je automatisch alleen op artikelnummer, code of EAN; een omschrijving is een voorstel dat je zelf controleert. Vrachtkosten vul je ook met de hand in.

## Changelog
Nieuwe stack: `POST /api/purchasing/documents/read` (recht `voorraad`, eigen AI-sleutel, deelt het dagplafond), `OrderDocumentReader`/`OrderDocumentMatcher`, vracht en document inlezen in het ontvangstformulier. Melding: TAK-0021, TAK-0020.
