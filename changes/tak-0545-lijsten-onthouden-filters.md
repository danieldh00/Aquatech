---
titel: Lijsten blijven staan zoals je ze achterliet
bump: minor
---

## Nieuws
- Elke lijst onthoudt je zoekopdracht, filters, sortering en pagina als je teruggaat of ververst.
- Een link naar een gefilterde lijst kun je delen. Je collega ziet dezelfde lijst.
- [verkooporders.inzien] Het zoekveld links vindt nu ook bestellingen, op nummer en naam.
- [verkooporders.inzien] De klantkaart toont de laatste tien bestellingen van de klant.
- [inkoop.inzien] Het zoekveld links vindt nu ook inkooporders, zendingen en leveranciers. Zoeken op referentie, container of BL-nummer werkt ook.

## Changelog
- Melding: TAK-0545. One composable `useListAddress` keeps search, filters, sort and page of every list in the address and replaces the watchers per screen. The trail in the top bar and a screen that closes itself go back to the last list with its filters (`listReturn.ts`). `UiTable` has `v-model:row-sort`; `UiPager` goes to the last page when the page asked for does not exist.
- Sidebar search has the groups Bestellingen, Inkooporders, Zendingen and Leveranciers, each only with its right and module and within the own organisation. The customer card has the latest ten sales orders.
