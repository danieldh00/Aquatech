# Contact page via the new technique

Switch `shopVueContact` (Beheer > Instellingen > Webshop: nieuwe techniek, default on). On: `/contact/` is drawn by Laravel + Vue SSR (`Shop/ContactPage`). Off, on failure or for POST: the old storefront answers (`X-Accel-Redirect: @old_shop`). Preview always at `/test/contact/`; its form posts to the real address. Same DOM, SEO and design as the old page (0 px diff at 1440 and 375, Lighthouse equal). Melding: TAK-0171. See ADR 0154.

The page data (view model) is built by Laravel itself since Melding TAK-0183 (`NativeShopPages::contact`, see `webshop-paginagegevens-php.md`); with `shopPhpModels` off, or for a preview (`?voorbeeld=1`), it still comes from the old storefront (`storefront-vue-contact-model.js` on `/__shop-vm/contact/`).
