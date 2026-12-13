# Offerte omzetten naar bestelling (2026-12-13)

## Wat
- ADR 0129, migratie 0487: een geaccordeerde offerte wordt met *Omzetten naar bestelling* (kaart *Bestelling* op de offerte, recht `beheer`) een webshopbestelling op rekening met exact de bedragen van de offerte; vrije voorraad gereserveerd, de rest wacht; leveranciersbestellingen worden klaargezet. Geweigerd naast een werkorder of factuur, en nooit twee keer.
- Bestanden in het offertedomein: `Quotes/QuoteOrderConverter.php`, `Quotes/Http/QuoteOrderController.php`, twee routes in `quotes-routes.php`; frontend alleen `components/quotes/QuoteOrderCard.vue`, `api/quoteOrders.ts` en één regel kaart in `OfferteView.vue`.
- Reviewpunten PR 737: taal leverancier leeg = automatisch (migratie 0142), laatst gemailde volgcode bewaard (migratie 0277).

## Volgt
- Koppeling met de offerte bij de import van oude bestellingen.

## Handwerk voor de eigenaar
Geen.
