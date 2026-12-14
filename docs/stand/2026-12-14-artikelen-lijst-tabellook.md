# Artikelen list and shared table look like the old app (2026-12-14)

- Shared `UiTable`: vertically centred rows, row tint on hover, plain links, monospace `.code`, small `.sub` second line,
  bold header; optional `rowClass`. `UiPager` has a `classic` layout ("Per pagina" + range left, "‹ Vorige / Pagina x van y / Volgende ›" right).
- Artikelen list: old intro text, five KPI tiles (`kpis.tracked` = active stock-managed articles, `kpis.reserving_orders` = work orders with a reservation),
  header checkbox instead of "Kies", columns Op voorraad / Gereserveerd (+ "N werkorders") / Beschikbaar (+ Bijbestellen pill) / Minimum / Verkoopprijs (+ "× factor") / Marge / Webshop (Gekoppeld = published) / Waarde,
  article groups show the sum of their sub-articles and open with the caret (`GET /api/articles?group=<id>`), page size 25.
- Open: articles with `stock_managed = false` still show empty stock cells (rule of the existing API); sorting while a group is open sorts the sub-rows among the others; the sidebar submenu of Artikelen is not touched (app shell).
