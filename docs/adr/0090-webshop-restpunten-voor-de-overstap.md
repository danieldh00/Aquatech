# 0090 Webshop: restpunten vóór de overstap

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0046, 0049, 0057, 0061

## Context
ADR 0061 noemde wat in de API-stand van de shop nog ontbrak. Een deel moet er vóór de overstap zijn: dubbele bestellingen na een time-out, een bestelhistorie die alles ophaalt, mails bij een retour, een beheerscherm voor retouren en terugbetalen, en twee open punten uit de import van oude bestellingen.

## Besluit
- **Idempotency-Key bij bestellen.** `POST /api/shop/orders` neemt de kop `Idempotency-Key` aan (8-200 tekens, letters, cijfers en `-_:.`). Alleen de SHA-256 staat bij de bestelling (`web_orders.idempotency_key_hash`, uniek per organisatie waar gevuld, migratie 0476). Een herhaling met dezelfde sleutel geeft 200 met dezelfde bestelling (`replayed: true`) en voor een gast hetzelfde gasttoken (uit `guest_token_sealed`). Een andere klant, of een gast met een ander e-mailadres, krijgt 409 `idempotency_conflict` en nooit de bestelling; dat geldt ook voor dezelfde klant met een andere bestelling onder dezelfde sleutel (SHA-256 van het hele verzoek in `idempotency_request_hash`). Een advisory lock per sleutel houdt twee gelijktijdige pogingen bij één bestelling. Zonder kop blijft alles zoals het was.
- **De shop stuurt de sleutel.** Het afrekenformulier draagt een verborgen `orderKey` (uuid) die gelijk blijft als het formulier na een fout terugkomt; na een verbindingsfout probeert de shop één keer opnieuw met dezelfde sleutel.
- **Bestelhistorie per pagina.** `/api/shop/customers/{id}/orders` en `/api/shop/account/orders` nemen `page` en `per_page` (standaard 20, hoogstens 50) en geven `meta` {page, per_page, total, has_more}. De shop vraagt alleen de pagina die hij toont.
- **Mails bij een retour.** Aanvraag (klant + melding naar het bedrijfsadres uit `quoteProfile`), goedgekeurd (met retouradres uit `quoteProfile`), afgewezen (met reden) en afgehandeld (met het terug te betalen bedrag). Via de wachtrij, na de commit; zonder mailinstellingen of bij een fout blijft de retour gewoon staan (log). Intrekken geeft geen mail.
- **Beheerscherm.** `/app/retouren` en `/app/retouren/:id` (recht `beheer`): lijst, beslissen (geheel, deels of afwijzen) en afronden met voorraad en terugbetaling; bij een online betaalde bestelling een blok Terugbetalingen met de knop Terugbetalen.
- **Import oude bestellingen.** Een bestelling die de import overslaat (nummer bestaat al, onleesbaar) laat geen voorraadreservering meer achter: de import geeft ze vrij via de poort `SkippedOrderStock` (domein Voorraad, `StockSkippedOrderStock`), telt ze (`reservations_released`) en meldt overgeslagen bestellingen in de uitvoer. `CustomerDirectory::known()` negeert id's die geen uuid zijn (test).
- **Geparkeerde DPD-labels** worden al elk uur na 7 dagen opgeruimd (`ShippingLabels::sweepParked`, PR 685); geen wijziging.

## Gevolg
- Een time-out na een geslaagde bestelling geeft geen tweede bestelling meer.
- Nog open in de API-stand (volgende stap): levermethodes en levertijd per artikel uit de API, btw verleggen, groothandel, retouren vanuit de shop, dropshipping, factuur-PDF, account na gastbestelling, offerte aanvragen.
