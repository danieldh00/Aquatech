---
titel: Doelgroeptags in het nieuws rechtgezet
---

## Changelog
Ongeveer 45 nieuwspunten in `frontend/nieuws/releases.js` hadden de doelgroeptag achter de tekst (`... [voorraad]`) in plaats van als `for:`, waardoor de tag in de tekst stond en iedereen het punt zag. Eenmalig rechtgezet. De releaseguard (`audienceOnlyChange`) accepteert alleen die ene omzetting; `checkFragments` weigert voortaan een fragment met een tag achter de tekst.

Tags die geen recht zijn (`updates`, `webshop`, `offline`) zijn omgezet naar een bestaand recht (`beheer`, `beheer`, `werkorders`), want anders zag alleen een hoofdbeheerder die punten. `checkFragments` weigert voortaan een onbekend recht in een fragment.
