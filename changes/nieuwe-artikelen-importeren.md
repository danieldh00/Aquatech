---
titel: Nieuwe artikelen importeren met een vast sjabloon
---

## Nieuws
- [voorraad] Op Import en export staat nu "Nieuwe artikelen importeren": een Excel-sjabloon met twaalf kolommen en een blad met toegestane waarden. Je ziet eerst per regel wat nieuw, bestaand of fout is, kunt de fouten als Excel downloaden en daarna de goede regels opslaan. Nieuwe artikelen staan niet in de webshop; een bestaande code verandert alleen de inkoopprijs.

## Changelog
Nieuwe stack: `NewArticleImport` met routes `GET /api/articles/import-new/template` en `POST /api/articles/import-new` (controleren, opslaan, `errors` = foutenoverzicht), kaart `NewArticleImportCard` op de importpagina. Melding: TAK-0019.
