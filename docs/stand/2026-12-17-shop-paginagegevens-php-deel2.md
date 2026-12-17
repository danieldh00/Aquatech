# Stand 2026-12-17: shop page data built in Laravel, part 2 (Melding: TAK-0183)
- What stands: the home page (/, /test/) and the CMS pages (over-ons, kennisbank, kennisbank/<rubriek>/, kennisbank/<rubriek>/<slug>/, advies/, advies/<slug>/, pagina/<slug>/ of kind informatie, also under /test/) no longer ask the old storefront for their model (HomePageModel, CmsPageModel, NativeShopPages::home/cms). Proven equal to the storefront's own code on 160 generated cases (home incl. empty catalogue, own pages, articles, landings, indexes, unknown pages).
- Deliberate differences: none in the model. A CMS address this app cannot build (default legal pages such as pagina/algemene-voorwaarden/ without an own page, unknown pages = 404) still goes to the old storefront, as does a preview (?voorbeeld=1).
- Still from the old storefront: the default legal pages (needs legal-pages.js + cookie notice port), 404 pages, category, search, product, cart, wholesale, account, checkout and order page models.
- Next: category/search/product (catalogue; ShopCards::pickItem/listCard are ready), then cart, wholesale, account, checkout and order pages.
- Handwork for the owner: none.
