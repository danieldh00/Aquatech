---
titel: Testdata voor de ontwikkelomgeving
---

## Nieuws

## Changelog
- `php artisan testdata:vullen` (ADR 0167): herkenbare testdata (TEST-nummers, @example.test) met klanten, artikelen, bestellingen in elke status, retouren, offertes, werkorders en facturen; `--opnieuw` en `--weg` halen de set met alles wat er tijdens het testen bij kwam weg. Alleen met `TESTDATA=aan` in de stack.
- Servertaken: kanaal `develop` met handtekeningcontrole per kanaal (een master-stack accepteert alleen master-builds), testdata aanvullen na een update, servertaak 0023 `ontwikkelomgeving` en host-taak 040.
