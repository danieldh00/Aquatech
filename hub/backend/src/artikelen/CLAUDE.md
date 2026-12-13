# Artikelen, voorraad en inkoop (backend/src/artikelen)

Only the rules for this folder; on conflict the root `CLAUDE.md` wins. The full memory is in the root `CLAUDE.md` (search by term).

- Change stock only via `stock.book` (FIFO layers), never `on_hand` directly. Book a purchase receipt via `purchaseOrders.receive`, never `stock.book` yourself.
- A storage function that returns an error instead of throwing must not have written anything half inside `transaction`: validate first. `transaction` does not nest.
- Sales price from purchase price via `PriceFactor.priceFrom`/`roundPrice`; several new sales prices via `stock.setSalePrices`. Order: price factor article > preferred supplier > deepest category > default, then rounding.
- New code that deletes an article or creates an artikelgroep also wipes `item_packagings`, supplier references and `purchase_proposal_dismissals`.
- Labels via `ItemLabels.print`, barcodes via `Barcode`. EAN is unique across articles and packagings (`eanTaken`).
- Order proposals are never ordered automatically (drafts only); approval = `place`.
- A new migration goes only in `PG_MIGRATIONS` (pgschema.js); take the next free number on `master`.

- Freight (`freight.js`, migration 118): freight is stored per stock layer (`freight_unit_cost`, source geschat|handmatig|factuur) and counts in the cost price (`effectiveCost` in stock-costs.js); change layer freight only via `stock.setLayerFreight`. Rule: artikel > artikelgroep > second category > main category > `freightSettings.defaultPct`; distribution via `allocate` (percentage first, rest to loading meters, otherwise purchase value). Sales prices do not follow freight automatically.
