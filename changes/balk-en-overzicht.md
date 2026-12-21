---
titel: Niets meer achter de bovenbalk, compacter Back-ups-overzicht
---

## Nieuws
- Bij scrollen verdwijnt er geen inhoud meer achter de bovenbalk: het menu van Beheer (met "Zoek instelling…") en vaste balken in Modules en Planning blijven eronder staan.
- [beheer] Het tabblad Overzicht van Back-ups is compacter: vier kaarten naast elkaar zonder lege vlakken, de details van de hersteltest en de verdeling van de schijfruimte zitten achter een uitklapregel, en de schijfruimte heeft een gebruiksbalk.

## Changelog
- Melding: TAK-0319, TAK-0320. `--topbar-height` is 60px (was 56px) en op de telefoon `max(56px, safe-area + 44px)`; `html { scroll-padding-top }` houdt ankers en focus onder de balk. Sticky offsets in BeheerLayout (ook `max-height` met eigen scroll), ModulesView en werkorders (`.pg-head`) volgen de balk. Bewaking: unit-test `sticky-offsets.spec.ts` (elke sticky `top` gebruikt `--topbar-height`) en e2e `findHeaderOverlap` per scherm op 1440 en 375. De e2e-mock van Back-ups was verouderd (`restore_test` ontbrak) en toont nu de echte pagina. Back-ups Overzicht: kaarten `align-items: start`, `<details>` voor hersteltest-details en schijfverdeling, `<meter>` voor schijfgebruik. Geen backendwijziging.
