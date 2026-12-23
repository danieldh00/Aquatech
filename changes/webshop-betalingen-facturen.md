---
titel: Betalingen, bestellingen en facturen kloppen tot op de cent
---

## Nieuws
- [verkooporders.inzien] Een betaling die dubbel of te laat binnenkomt, wordt precies één keer verwerkt of teruggestort, en altijd op de juiste betaling.
- [verkooporders.inzien] Een bestelling waarvan al iets verzonden is, kun je niet meer annuleren. Voer dan een retour in.
- [verkooporders.inzien] Bij Nieuwe bestelling kun je pas bevestigen als de verzendkosten in het totaal staan.
- [verkooporders.inzien] De orderbevestiging toont de btw per tarief, net als de factuur.
- [verkooporders.inzien] Een offerteregel met een verpakking reserveert in de bestelling het juiste aantal stuks.
- [facturen.inzien] De factuur van een bestelling uit een offerte is nu altijd precies het bedrag van de offerte, ook bij een particuliere klant.
- [facturen.inzien] Een aanbetaling op een conceptfactuur blijft een aanbetaling als je het concept opslaat.
- [facturen.inzien] Een retour over meerdere leveringen crediteert elke factuur die erbij hoort, en deelcreditfacturen tellen samen precies op tot de factuur.
- [facturen.inzien] Een betalingsherinnering vraagt alleen het bedrag dat nog openstaat. Een volledig gecrediteerde factuur telt niet meer mee als te laat.
- [facturen.inzien] Markeren als geëxporteerd kan na het downloaden van de Excel en geldt alleen voor de facturen in dat bestand.
- [facturen.inzien, werkorders.inzien] Verlaat je een factuur of werkorder met niet-opgeslagen invoer, dan vraagt het scherm eerst of je dat zeker weet.

## Changelog
Fixes from the code review of 2026-12-23 (Melding: TAK-0387): payment checks lock the order and book in one transaction, the payment webhook answers 503 when the provider is silent, late payments are refunded on the payment itself, a refund is looked up before it fails, partly shipped orders cannot be cancelled, orders via a work order count for the on-account limit until invoiced, a reopened order gets a new reservation time, VAT per rate on the confirmation, guest token cookie after every guest checkout, wholesale prices in chunks, packaging factor on orders from a quote.

Invoices (Melding: TAK-0382): quote orders and their invoices in prices excl. VAT, `is_deposit` kept on update, credits per invoice of a return (migration 0662), last partial credit takes the remainder, proportional fixed discount, additional invoice dated today, reminders ask the outstanding amount, export marking bound to the downloaded file, debtors per customer, double online payment audited, finalize locks before reading, credited invoices out of open and overdue, unsaved guard on invoice and work order.
