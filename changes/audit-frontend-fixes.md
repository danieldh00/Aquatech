---
titel: Merken, Terugzetten uit back-up en teksten van subartikelen hersteld
---

## Nieuws
- [voorraad] De lijst met merken in Merken & soorten toont weer de merken en is te wijzigen.
- [beheer] Zoeken in een back-up (Terugzetten uit back-up) toont de gevonden records weer in het herstelscherm.
- [voorraad] Artikelgroepen tonen weer "subartikelen" in plaats van een verkeerd woord.
- [voorraad] De knop voor ontbrekende webshopartikelen zet een subartikel op concept niet meer terug in de webshop.
- [offertes] Een aanbetaling van een rond bedrag (bijv. € 100,00) geeft een aanbetalingsfactuur met precies dat bedrag, geen cent minder.

## Changelog
- FU-02: unieke id's (`mgr-table` voor Merken, `rs-list` voor Terugzetten); test `html-ids.test.js` faalt bij een dubbele id in een pagina.
- FU-19: zichtbare teksten, CSS-regel `tr.articleGroup` en `offsetParent` hersteld; test `subartikel-woorden.test.js`.
- FU-38: de herstelstap `reshown` in `addMissingShop` is verwijderd.
- FU-17: `QuoteCore.depositSplit` kiest per btw-groep een netto/bruto-paar dat na afronden exact sluit; test in `deposit-invoice.test.js`.
