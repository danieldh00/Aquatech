---
titel: Doelgroeptags in het nieuws rechtgezet
---

## Changelog
Ongeveer 45 nieuwspunten in `frontend/nieuws/releases.js` hadden de doelgroeptag achter de tekst (`... [voorraad]`) in plaats van als `for:`, waardoor de tag in de tekst stond en iedereen het punt zag. Eenmalig rechtgezet. De releaseguard (`audienceOnlyChange`) accepteert alleen die ene omzetting; `checkFragments` weigert voortaan een fragment met een tag achter de tekst.
