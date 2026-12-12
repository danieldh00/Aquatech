# 0046 Webshop-API: bestellingen en online betalen in de nieuwe stack

Datum: 2026-12-12 · Status: aangenomen

## Context
De bestaande shop (Node, `storefront*.js`) blijft en wordt gevoed door de nieuwe API (ADR 0015). Na catalogus en prijzen (ADR 0045) moet de shop bestellingen kunnen plaatsen, tonen en online laten betalen via de nieuwe stack. Oude bron: `hub/backend/src/webshop/web-orders.js`, `web-payments.js`, `mollie.js`, `guest-orders.js`.

## Besluit
- **Tabellen** (blok 0470-0519): `web_orders` (nummer `WEB-<jaar>-0001` per organisatie, bedragen in centen, adressen als jsonb, gast alleen met SHA-256 van zijn token), `web_order_lines` (momentopname van de geprijsde regel, `stock_per` = basiseenheden per besteld stuk) en `web_order_payments` (één rij per betaalpoging bij Mollie).
- **Plaatsen** (`POST /api/shop/orders`, shopsleutel): de API prijst de wagen opnieuw met `ShopPricer`; de shop levert nooit productprijzen. Niet alles bestelbaar = 409 `cart_not_orderable` met de geprijsde wagen. Een gast is altijd particulier en betaalt altijd online; een klant mag op rekening. Het gasttoken (`gst_…`) komt één keer terug; de shop bewaart het in zijn cookie en de mail.
- **Verzendkosten** komen voorlopig van de shop (verzendregels, levermethodes en levertijden blijven in `shipping.js`/`delivery-rules.js` tot ze zelf worden omgezet). De API controleert methode en bedrag (0-1000 euro, afhalen = 0) en rekent de btw (21%). Het afleveradres is al door de shop tegen PDOK gecontroleerd; de API controleert de vorm.
- **Toegang**: een bestelling van een klant alleen met zijn `customer_id`, een gastbestelling alleen met kop `X-Guest-Token`; anders 404. De shopsleutel is vertrouwd, maar een verkeerde bezoeker ziet zo nooit andermans bestelling.
- **Betalen**: `PaymentGateway` (standaard: geen aanbieder, online betalen uit; 409 `payment_unavailable`). `MollieGateway` praat met Mollie v2; de sleutel komt uit de instellingen van de organisatie zodra het domein Instellingen op master staat (dan wordt de binding daar gezet). De uitkomst komt altijd uit een opvraging bij Mollie: de webhook (`POST /api/public/webshop/payments/{order}`, openbaar, begrensd) en de terugkeer zeggen alleen "kijk opnieuw". Een betaling telt alleen met het eigen order-id in de metadata en het juiste bedrag. Betaald wordt één keer gezet (voorwaardelijke update), met audit en het event `WebOrderPaid` na de commit (facturen en bevestigingsmail haken daar later op in).
- **Voorraad**: `OrderStock` (reserveren bij plaatsen binnen de transactie, vrijgeven bij verlopen betaling). Standaard doet hij niets; het domein Voorraad bindt zijn eigen klasse.
- **Limiet vóór de sleutel**: de shoproutes hebben de limiet vóór de controle van de shopsleutel, zodat ook raden van sleutels begrensd is (reviewpunt PR 667).

## Gevolgen
- Nog niet omgezet: shopaccounts (inloggen, registreren, wachtwoord), annuleren, verzenden, deelleveringen, retouren, terugbetalen, verlopen van onbetaalde bestellingen (uurtaak), bevestigingsmails, captcha en limieten per e-mailadres voor gasten. Die volgen per onderdeel; de oude shop doet ze tot de omschakeling.
- De shop (`hub/`) gebruikt de nieuwe routes nog niet; dat gebeurt bij de omschakeling per onderdeel.
- Oude bestellingen worden later met een import overgezet (blok 0900).
