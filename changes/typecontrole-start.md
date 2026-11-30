---
titel: Typecontrole in kleine stappen
---

## Changelog
Stapsgewijze typecontrole van de backend zonder herschrijving: `// @ts-check` + JSDoc, `typescript`/`@types/*` alleen als devDependency, geen bouwstap, de runtime verandert niet.
- `tsconfig.json` (`allowJs`, niet strikt; `checkJs` uit: een bestand doet mee met `// @ts-check` bovenaan). 125 bestanden worden al gecontroleerd, de rest staat in `tools/typecheck-baseline.json` (alleen korter maken).
- `tools/typecheck.js` (`npm run typecheck`) en `test/typecheck.test.js` (onderdeel van `npm test`, dus geen aanpassing van de CI-workflow): elk bestand buiten de lijst heeft de pragma, `tsc --noEmit` vindt geen fouten.
- Datamodel: `src/database/row-types.js` wordt uit het schema gegenereerd (`npm run row-types`, de test controleert dat het bestand klopt) met een `@typedef` per tabel; gebruik als `Partial<import("../database/row-types").StockItemsRow>`. Eerste gebruik: artikel-, factuur-, werkorder- en webbestelrijen.
- JSDoc-typen van enkele kernbestanden (stock, invoices, workorders, web-orders, table-rows) gecorrigeerd waar ze niet bij de code pasten.
