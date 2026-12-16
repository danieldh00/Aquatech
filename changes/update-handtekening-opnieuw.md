---
titel: Updatecontrole meldt minder vaak een onbevestigde handtekening
---

## Nieuws
- [beheer] *Nu controleren op updates* geeft niet meer af en toe "handtekening niet bevestigd" bij een kortstondige storing: de server probeert de controle eerst nog twee keer.

## Changelog
- Servertaak 0002 (`resolve`): een mislukte `cosign verify` op de kanaal-tag wordt tot 3 keer geprobeerd (wachttijd `HUB_SIGN_RETRY_DELAY`, standaard 20 s) voordat de run stopt met "handtekening … niet bevestigd". Vangt tijdelijke fouten van Rekor/TUF/registry en het korte venster waarin `images.yml` de tag `master` al had gepusht maar nog niet ondertekend. Test in `ops/servertaken/tests/0002.test.sh`.
