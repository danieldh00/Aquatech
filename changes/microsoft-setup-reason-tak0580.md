---
titel: Duidelijke melding als inrichten met Microsoft niet lukt
---

## Nieuws
- [beheer] Lukt "Automatisch inrichten met Microsoft" niet, dan zie je nu de reden in plaats van alleen "Er ging iets mis". Dat geldt voor mail en voor inloggen.
- [beheer] Op een testomgeving staat bij Microsoft 365 welke mail echt weggaat: alleen mail die je zelf met een knop verstuurt.

## Changelog
- Een mislukte stap van het automatisch inrichten geeft 422 met de reden in plaats van 502, waarvan het scherm de tekst niet toonde (Melding: TAK-0580).
- Nieuwe stand `EGRESS=test` voor een server met een kopie van productie: koppelingen werken met testaccounts, mail met een knop gaat echt weg en automatische mail blijft in het log. Te kiezen met servertaak 0027 (ADR 0185).
