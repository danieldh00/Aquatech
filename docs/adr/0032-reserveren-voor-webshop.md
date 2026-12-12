# 0032 Reserveren voor de webshop

Datum: 2026-12-12. Status: aangenomen.

## Besluit
- `App\Domains\Stock\StockOrderStock` implementeert `OrderStock` van de webshop (ADR 0046). De `#[Bind]` op de interface wijst naar deze klasse; `NoOrderStock` blijft alleen voor tests die over prijs of betalen gaan.
- `reserve` draait in de transactie van de bestelling. Het neemt een advisory lock per organisatie (`stock_reserve:<tenant>`), leest de vrije voorraad (`StockDirectory::available`: voorraad min reserveringen, naar beneden afgerond, basiseenheid) en weigert met 409 `cart_not_orderable` (`short` = artikel-id's) als iets tekortschiet. De bestelling valt dan weg.
- Bij gelijke artikelen op meerdere regels (bijvoorbeeld stuk en doos) telt de som. Aantallen komen al in de basiseenheid binnen (`qty * stock_per`).
- De reservering staat in `stock_reservations.web_order_id` en vervangt een eerdere van dezelfde bestelling (opnieuw betalen na een verlopen betaling).
- `release` wist de reservering bij annuleren en bij een verlopen betaling.

## Waarom
- De lock voorkomt dat twee bestellingen tegelijk het laatste stuk pakken; de eerdere controle in de winkelwagen (`StockAvailability`) is alleen een voorcontrole.
- Geen aparte reserveringstabel of eigen status: dezelfde `Reservations` als werkorders.

## Nog niet
- Verzenden/afboeken van de reservering bij een zending (komt met orderpick, golf 3).
- Backorders: bestellen zonder voorraad kan niet.
