# ADR 0003: Geen stagingomgeving

**Status:** geldig · **Besluit van:** Daniël, 2026-11-25

## Besluit
De tweede opstelling op apps01 is verwijderd (servertaak 016). Wijzigingen gaan via een PR naar `master` en worden na de merge automatisch uitgerold; er is geen tussenomgeving.

## Reden
Niet meer nodig; het kostte capaciteit op een kleine VM.

## Gevolg
Zekerheid komt uit CI, de migratie-proefrun (`migration-dry-run.sh`), de hersteltest en de rooktests na een release. Niet opnieuw voorstellen.
