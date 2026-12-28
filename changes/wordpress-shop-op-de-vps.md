---
titel: WordPress-shop in eigen containers op de VPS
---

## Nieuws
- [beheer] In Beheer > Systeem > Updates staat een nieuwe servertaak voor de VPS. Die zet de huidige WordPress-shop vanuit een Duplicator-back-up klaar in eigen containers, los van AquaTech.

## Changelog
- Servertaak 0024 en stack `ops/wpshop` (MariaDB, WordPress, nginx, eigen tunnel; ADR 0181): terugzetten als afgeschermde testkopie of met `--live`, nachtelijke back-up en terugzetten daarvan. Regel 011 in het vaste commando van de VPS.
