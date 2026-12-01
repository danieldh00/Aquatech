---
titel: Zware lijsten blokkeren de server niet meer
---

## Nieuws
- Grote lijsten in Beheer (voorraad, bestellingen, gebruikers, auditlog, artikelkeuze, bestelvoorstel, mutaties) laden vlotter en houden de rest van de app snel, ook als er veel gegevens zijn.

## Changelog
- Lastmeting (`tools/load-measure.js`) heeft `--schaal klein|middel|groot` (`tools/load-scale.js`): vult het testschema met extra voorraadartikelen, mutaties, bestellingen, auditregels, historie en gebruikers, zodat zware routes zichtbaar worden.
- Via `db.async` (pool): `GET /api/stock`, `/api/stock/articles`, `/api/stock/reorder`, `/api/stock/movements`, `/api/stock/shop-products`, `/api/stock/code-conversion`, `/api/admin/web-orders`, `/api/admin/audit` en `/api/admin/users`. Nieuwe `…Async`-varianten naast de synchrone functies (`stock.listAsync`, `articleChoicesAsync`, `reorderProposalAsync`, `movementsAsync`, `orders.listAsync`, `store.listAuditAsync`, `listUsersAsync`, `codeGroups.aliasesByItemAsync`, `codeConversion.proposalsAsync`); de SQL staat op één plek per functie.
