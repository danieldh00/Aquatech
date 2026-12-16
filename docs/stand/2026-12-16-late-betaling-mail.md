# Mail bij late of dubbele betaling (Melding: TAK-0055)

1. **Wat er staat:** een betaling op een geannuleerde bestelling, of een tweede betaling op een al betaalde bestelling, wordt direct teruggestort (terugbetaling via `Refunds::request`) en de klant krijgt één mail "Je betaling voor bestelling … wordt teruggestort" (`LatePaymentText`, woord voor woord als de oude app, gouden bestand `winkelmails.json`). De mail staat versleuteld in de wachtrij; een mailfout of ontbrekende mailserver blokkeert de terugbetaling nooit.
2. **Eén keer:** alleen de aanroep die de betaling naar `paid` zet (voorwaardelijke update op de betalingsrij) start de terugbetaling en de mail; een herhaalde webhook doet niets.
3. **Audit:** `webshop_payment_after_cancel` (bestond al) en nieuw `webshop_payment_duplicate`.
4. **Keuze van de bouwer:** bij een dubbele betaling kiest `Refunds::request` zelf een van beide betalingen (zelfde bedrag); voor de klant maakt dat niet uit.
5. **Wat nog niet:** de Bewaking-melding "webshop-terugbetalen" van de oude app (terugbetaling mislukt) bestaat hier nog niet; een mislukte aanvraag staat in het log.
6. **Handwerk voor de eigenaar:** geen.
