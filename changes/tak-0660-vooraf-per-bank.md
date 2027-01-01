---
titel: Vooraf betalen per bank in de webshop
bump: minor
---

## Nieuws
- Klanten kunnen in de webshop kiezen voor "Vooraf overmaken per bank", ook zonder account en ook als online betalen uit staat. Het bedrag, de IBAN, de naam en het bestelnummer staan op de bestelpagina en in de mail. Op de pagina staat ook een QR-code voor de bank-app.
- [verkooporders.bewerken] Zo'n bestelling wacht op "Betaling ontvangen". Daarna komt de factuur en kan de bestelling gepickt worden.
- [beheer] Staat er nog geen IBAN of naam bij de bankgegevens, dan zie je dat bij Webshop > Betalen. De keuze is dan niet zichtbaar in de webshop.

## Changelog
Elke webshopklant kan vooraf per bank betalen (Melding: TAK-0660, ADR 0173). De bestelling volgt de bestaande vooraf betaalde verkooporder: niet picken voor de betaling, factuur bij "Betaling ontvangen", herinnering na 7 dagen en voorraad vast zolang als bij op rekening. Conceptbestellingen bij de leverancier komen er pas na de betaling. Zulke bestellingen tellen voor de betaling niet mee in de KPI's "Te verzenden bestellingen" en "Webshop-omzet". Het aantal onbetaalde bestellingen per bezoeker en per klant is begrensd. De tekst "Betaling" in de voorwaarden is aangepast.
