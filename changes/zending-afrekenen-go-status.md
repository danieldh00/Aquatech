---
titel: Zendingen en afrekenen: kleine verbeteringen
---

## Nieuws
- [verkooporders.inzien] Bij een geannuleerde bestelling kun je geen nieuwe zending meer maken. Zendingen die er al waren, blijven zichtbaar.
- [inkoop.inzien] Na "Annuleren bij GO!" of "Aanmelden bij GO!" klopt de status van de transportopdracht meteen, zonder de pagina te verversen.
- Webshop, Afrekenen: het vinkje "Ik bestel zakelijk, zonder bedenktijd" verspringt niet meer als het btw-nummer wordt gecontroleerd.

## Changelog
`POST /api/webshop/sales-shipments` refuses a cancelled order (422, checked under the lock of the order), the order shows no
"Zending maken" any more and the shipment screen shows the reason. `GoPanel` reports a registration or cancellation, so the
sales and purchase cards read the shipment again. The checkout reserves room for the longest result of the VAT check.
Melding: TAK-0440, TAK-0438, TAK-0437.
