---
titel: Merken, Terugzetten uit back-up en teksten van subartikelen hersteld
---

## Nieuws
- [voorraad] De lijst met merken in Merken & soorten toont weer de merken en is te wijzigen.
- [beheer] Zoeken in een back-up (Terugzetten uit back-up) toont de gevonden records weer in het herstelscherm.
- [voorraad] Artikelgroepen tonen weer "subartikelen" in plaats van een verkeerd woord.
- [voorraad] De knop voor ontbrekende webshopartikelen zet een subartikel op concept niet meer terug in de webshop.

## Changelog
- FU-02: unieke id's (`mgr-table` voor Merken, `rs-list` voor Terugzetten); test `html-ids.test.js` faalt bij een dubbele id in een pagina.
- FU-19: zichtbare teksten, CSS-regel `tr.articleGroup` en `offsetParent` hersteld; test `subartikel-woorden.test.js`.
- FU-38: de herstelstap `reshown` in `addMissingShop` is verwijderd.
