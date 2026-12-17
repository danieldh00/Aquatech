# Stand 2026-12-17: shop page data built in Laravel, part 3 (Melding: TAK-0183)
- What stands: the main category and category pages (/groep/<slug>/, /categorie/<slug>/, also under /test/) no longer ask the old storefront for their model (BrowsePageModel, NativeShopPages::browse). The address query is parsed exactly as Express (qs 6.16) did (ShopQuery), the specification filters (ShopSpecFilters) and the packaging choices in API mode (ShopListPackagings) are ported. The last-list cookie (aquatech_laatste_lijst) is set as rememberList did.
- Proof: 220 generated category cases and 1500 query strings equal to the storefront's own code (tests/Unit/Pariteit/WinkelmodellenLijstenTest, fixture winkelmodellen-lijsten.json, `node scripts/omzetting/pariteit/winkelmodellen.mjs --check`).
- Deliberate differences: none in the model. Laravel writes the Set-Cookie attributes in lower case (path=/; secure; httponly; samesite=lax); browsers treat them the same.
- Still from the old storefront: unknown category (404 page), preview, and the search, product, cart, wholesale, account, checkout and order page models; default legal pages and 404 pages.
- Next: search page (reuse Catalogue\ShopSearch from TAK-0184 once merged, plus ShopSpecFilters/ShopListPackagings), then product page, cart, wholesale, account, checkout and order.
- Handwork for the owner: none.
