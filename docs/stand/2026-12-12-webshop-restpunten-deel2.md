# Webshop: restpunten vóór de overstap, deel 2 (2026-12-12)

## Wat
- Bestelpagina in API-stand (ADR 0091): retour aanvragen/intrekken, factuur-PDF (`shop/orders/{order}/invoice(.pdf)`, alleen definitief), account na betaalde gastbestelling (`POST shop/orders/{order}/account`, alleen die bestelling, gasttoken gewist).
- Zakelijk (ADR 0092, migratie 0479): btw verleggen met VIES-controle in de API (`VatShift`, bewijs op de bestelling, factuur 0% met vermelding), groothandelsvlag + klantkorting in het account, `POST shop/account/business-request`.
- Levering en dropshipping (ADR 0093, migraties 0164, 0485, 0486): levermethoderegels + levertijd per artikel (`GET|PUT /api/articles/{id}/delivery`) en per categorie (`GET|PUT /api/webshop/delivery-rules`), catalogus/prijzen geven `delivery`/`delivery_rules`, bestellen weigert een niet-toegestane methode (409 `shipping_method_not_allowed`); dropshipping met eigen pakbon (`PUT|GET|DELETE shop/orders/{id}/packing-slip`, orderpick gebruikt hem, afleverbewijs per mail).
- Offerte aanvragen vanuit de wagen (ADR 0094): `POST /api/shop/account/quote-requests`, concept via `QuoteBook`, `quote_request` in de prijzen, module `webshop-offerte` + instelling `shopQuoteRequestMinEuro` (ook in de overname van oude instellingen).
- Review deel 1: een herhaling met dezelfde `Idempotency-Key` maar een andere bestelling geeft 409 `idempotency_conflict` (hash van het verzoek in migratie 0476).

## Open
- Geen SPA-beheer voor levermethoderegels (alleen API); categorieregels uit de oude app worden niet geïmporteerd.
- Een gastlink werkt niet meer nadat de gast een account heeft gemaakt (bewust: token gewist).
