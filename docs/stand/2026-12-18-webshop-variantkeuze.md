# Shop variant dropdown shows option values again (TAK-0196)

## Wat er staat
- Cause: the feed gives `sub_values` as an object; the shop pages (category, search, product) read the feed in-process since TAK-0183 parts 3 and 4, where it stays an object, so the variant label fell back to the article code. `ShopCatalogue` now reads both forms.
- Order (TAK-0167) and notation (TAK-0141) are untouched.

## Wat nog niet
- The parity tests decode the feed from JSON, so they never saw the object form; the new unit test covers it. Other `(object)` fields of the feed (`spec_values`, `specs.filters`) are plain-ified by `ShopModelSource` and were not affected.

## Handwerk voor de eigenaar
- None. The shop catalogue cache (30 s) refreshes by itself after the release.
