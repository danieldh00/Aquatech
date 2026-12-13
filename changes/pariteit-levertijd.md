---
titel: Verwachte levertijd weer in de bestelbevestiging
---

## Nieuws
- [beheer] De bestelbevestiging noemt weer de verwachte levertijd die de klant bij het afrekenen zag (bijvoorbeeld "ca. 1-2 dagen", of "op aanvraag"), net als in de oude webshop. De melding aan het bedrijf zegt wat aan de klant is doorgegeven.
- [beheer] Ook de bestelpagina in de webshop toont de verwachte levertijd weer.

## Changelog
- Migratie `0528`: `web_orders.eta` (jsonb, nullable) met `{text, min, max, day_type}`, zoals oud `data.shipping.eta`.
- `POST /api/shop/orders` neemt `eta` aan (tekst ≤ 40, dagen 0-365 of null, `max ≥ min`, `calendar|working`); `OrderData::full` geeft `eta` terug. De shop (`api-web-orders.js`) stuurt de levertijd van de gekozen verzendoptie mee en zet `eta` weer om naar `shipping.eta` voor de bestelpagina.
- `OrderConfirmationText::etaSentence` = oud `DeliveryTimes.etaSentence`: `{levertijd}` in de bevestiging en "Aan de klant doorgegeven: …" in de melding aan het bedrijf.
- `webshop:import-oud` neemt `data.shipping.eta` over.
- Gouden test `bestelmail.json` opnieuw gemaakt met levertijden (80 gevallen).
