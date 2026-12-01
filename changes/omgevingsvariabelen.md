---
titel: Omgevingsvariabelen worden bij het opstarten gecontroleerd
---

## Changelog
- Structurele hiaat H-19. Nieuw `src/config.js`: lijst van alle omgevingsvariabelen die de server leest (type, standaard, uitleg, geheim ja/nee) met `readConfig` (controle) en `describeConfig` (opstartlogregel zonder geheimen, paden of adressen). `server.js` controleert ze bij het opstarten: een ongeldige `PORT` stopt de start, andere foute waarden (bijvoorbeeld `PG_POOL_SIZE=99`, `PG_TENANT_RLS=nee`) komen als waarschuwing in het log in plaats van stil terug te vallen op de standaard.
- `test/config.test.js` laat falen als `src/` een variabele leest die niet in de lijst staat. De code leest de variabelen nog zelf uit `process.env`; dat omzetten is bewust niet gedaan (tests geven eigen `env` mee).
