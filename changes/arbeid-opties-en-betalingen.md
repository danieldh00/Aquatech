---
titel: Offertes en betalingen: bedragen kloppen in bijzondere gevallen
---

## Nieuws
- [offertes.inzien] Installatie-offerte: een vaste arbeidspost telt de uren van een optie niet meer mee. De klant betaalt dus nooit arbeid voor een optie die hij niet kiest. Wil je de arbeid van een optie wel aanbieden, maak dan de arbeidspost zelf ook een optie.
- [verkooporders.inzien] Voeg je iets toe aan een betaalde bestelling, dan noemt de bevestiging alleen het bedrag dat echt betaald is. Voor de toevoeging staat er dat de klant een aparte factuur krijgt.
- [verkooporders.inzien] Is de aanbetaling van een offerte nog niet betaald, dan vragen de mail en de bestelpagina daar eerst om.
- [verkooporders.inzien] De aanbetaling van een offerte telt bij deelbestellingen nog maar één keer mee voor het maximum op rekening.

## Changelog
`InstallationCalculator` drops the link of a fixed labour post to an optional material line; an optional labour post always counts
it. The editor no longer offers that link. Melding: TAK-0443.
`OrderPayments::registerBankPayment` checks the order status again under the lock, `OrderConfirmations` leaves additions made
after the payment out of the paid amount, `PrepaymentInstructions` asks an open deposit first and `OnAccount` counts the new
order together with the other orders of its quote. Melding: TAK-0444.
