# Lists keep their filters, more in the search field (Melding: TAK-0545)

## What is there
- V-001: search, filters, sort and page of every list are in the address, through one composable. Details in `docs/features/list-address.md`.
- V-065: sales orders in the sidebar search and on the customer card (latest ten).
- V-063: purchase orders, inbound shipments and suppliers in the sidebar search. Details in `docs/features/global-search.md`.

## Choices
- Filters replace the address instead of adding a step, so the back button leaves the list in one press.
- The menu opens the plain list; the trail in the top bar and the browser's back button open the list as it was.
- `/offertes?status=…` no longer switches on "Van alle gebruikers" by itself: that is `alle=1` in the address. The dashboard tasks add it for whoever may see all quotes.
- The debtor list uses `zoek` like every other list; it was `q`.
- Shipments to customers are not in the search field: they are reached through their order.
- The guides of released meldingen (TAK-0539 to TAK-0544) are removed.

## Not included
- Lists inside a dialog or a form, such as choosing articles for a quote or orders for a freight invoice.
- The tab "Export boekhouding" of Facturen: choosing the tab Facturen again opens the plain list; the back button keeps the filters.

## For the owner
Nothing.
