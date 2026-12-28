# Betaalmomenten
A quote is paid in instalments: a percentage per moment, with what happens around it. Internal only; the customer reads nothing of it on the quote.
Where: backend/app/Domains/Quotes/Instalments/, frontend/src/views/offertes/QuotePaymentCard.vue, frontend/src/components/payment-plan/, frontend/src/views/BetaalschemasView.vue
ADR: 0176. Melding: TAK-0402

- Beheer > Modules > Offertes: betaalschema's (`/api/quotes/payment-schedules`): schedules, own moments, the default per kind and the days before the planned date for "Vóór levering materiaal". No default is set.
- Block Betaalmomenten on the quote: schedule, payment method, rows (sum 100%), events. Saves with the quote (`payment_plan`); after the acceptance with `PUT /api/quotes/{id}/instalments`, for what is not invoiced yet. Above 50% at the acceptance gives a warning, nothing more.
- Events: `mail` (send by itself, not at the delivery), `notice` (mail to the company X days before) and `reminder` (mail to the customer X days after the due date).
- Statuses per instalment, also on the sales order and work order of the quote: Nog niet aan de beurt, Aan de beurt, Klaar om te controleren, Aangevraagd, Betaald, Verrekend op de eindfactuur.
- `offertes-betaalmomenten` runs every hour (`InstalmentRound`): notices, and invoices for the moments that came. Needs the module Facturen.
- Texts: Beheer > Huisstijl > Mail-opmaak > Mailteksten, "Betaalverzoek per termijn" and "Herinnering per termijn", per kind.
- Quotes with the old single deposit keep it until someone chooses a schedule.

A copy of a quote keeps its payment moments, also an own moment that was removed from the settings since (Melding: TAK-0447).
A copy drops the date of an instalment "Op datum": sending asks for a new one. A draft without that date saves normally; only sending, sharing and accepting need it (Melding: TAK-0524).
