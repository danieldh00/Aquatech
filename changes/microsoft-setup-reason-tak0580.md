---
titel: Duidelijke melding als inrichten met Microsoft niet lukt
---

## Nieuws
- [beheer] Lukt "Automatisch inrichten met Microsoft" niet, dan zie je nu de reden in plaats van alleen "Er ging iets mis". Dat geldt voor mail en voor inloggen.

## Changelog
- Een mislukte stap van het automatisch inrichten geeft 422 met de reden in plaats van 502, waarvan het scherm de tekst niet toonde (Melding: TAK-0580).
- Nieuwe stand `EGRESS=microsoft` voor een server met een kopie van productie: alleen Microsoft is bereikbaar en mail blijft in het log. Te kiezen met servertaak 0027 (ADR 0185).
