# Shop page data built in Laravel

What: the data (view model) of a shop page is built by Laravel itself instead of fetched from the old Node storefront (`/__shop-vm/`), step by step per page, so the old storefront can go. Melding: TAK-0183. ADR 0154 (addendum).

Where: `backend/app/Domains/Webshop/Storefront/Models/`:
- `ShopCatalogue`: the catalogue from the API feed (`CatalogueFeed::build`): products, subartikelen, categories, main categories with counts, featured products, prices from the feed (port of `catalogFromFeed`/`buildCatalog`/`placeIn`). The menu groups are kept 30 s in the file cache (`ShopModelSource::groups`), like the storefront's catalogue cache.
- `ShopPublicContent`: the published content from Beheer (site, pages, menu tree) through `ContentSanitizer`, the defaults without a published version.
- `ShopLayout`: layout (header, menu, footer columns, legal links, payments) and head (title, noindex, canonical, OpenGraph, JSON-LD).
- `ShopPageState`: the visitor's flags (signed-in shop account and customer group, staff via a shop session or an app session, cart count, VAT choice, indexing, measurement IDs, captcha key) and the page headers (CSP, robots, caching, frame and referrer rules) the old storefront set.
- `HomePageModel`, `CmsPageModel`: the home page and the CMS pages; shared helpers `JsValue` (JavaScript string/number semantics), `ShopImages` (asset/media images with webp sources), `ShopCards` (product cards, `pickItem`), `ShopKnowledge` (knowledge base articles, landings, blocks, FAQ), `ShopPrices` (price text, packaging note). The whole catalogue is kept 30 s in the file cache (`ShopModelSource::catalogue`).
- `NativeShopPages`: the pages built here; `ShopPageRenderer::draw` draws a model with SSR.

Pages built here so far: contact page (`/contact/`), home page (`/`), Over ons, kennisbank (index, rubriek, artikel), advies (index, landing) and own pages of kind informatie (`/pagina/<slug>/`), each also under `/test/`. A CMS address this app cannot build (default legal pages without an own page, unknown pages) still goes to the old storefront.

Switch: `shopPhpModels` (Beheer > Instellingen > Webshop: nieuwe techniek, "Paginagegevens uit de nieuwe app", default on) is an emergency off only: off, the pages fetch their model from the old storefront again. A preview of unpublished content (`?voorbeeld=1`) always keeps the old path.

Settings now come from this app's Beheer (web address, indexing, Google Analytics/Clarity, captcha, payment methods in the footer, modules), not from the old storefront's copy.

Proof: `tests/Unit/Pariteit/WinkelmodellenTest` compares catalogue, content and the contact, home and CMS page models with the old storefront's own output on generated feeds, menus, content and visitor flags (fixture from `node scripts/omzetting/pariteit/winkelmodellen.mjs`, `--check` for staleness). `ShopContactPageTest`, `ShopHomePageTest` and `ShopCmsPageTest` cover flags per role, headers, preview and the emergency switch.
