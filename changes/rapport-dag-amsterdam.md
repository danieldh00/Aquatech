---
titel: Omzetrapport telt verkopen vlak na middernacht op de juiste dag
---

## Nieuws
- [beheer] Verkopen tussen 00:00 en 01:00 (zomer 02:00) staan nu op de juiste dag in het verkooprapport en de dashboardcijfers.

## Changelog
Melding: TAK-0148. Dagen in `SalesReport`, `KpiValues` en de datumfilters van Logboek, Archief en Inkoop-aandacht werden als Amsterdamse klokstring aan UTC-kolommen gebonden (1-2 uur verschoven). Grenzen gaan nu als UTC-moment mee. Test met vaste klok om 23:30 UTC.
