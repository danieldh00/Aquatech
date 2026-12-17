# Contact page via the new technique

Switch `shopVueContact` (Beheer > Instellingen > Webshop: nieuwe techniek, default off). On: `/contact/` is drawn by Laravel + Vue SSR (`Shop/ContactPage`, view model `storefront-vue-contact-model.js` from `/__shop-vm/contact/`). Off, on failure or for POST: the old storefront answers (`X-Accel-Redirect: @old_shop`). Preview always at `/test/contact/`; its form posts to the real address. Same DOM, SEO and design as the old page (0 px diff at 1440 and 375, Lighthouse equal). Melding: TAK-0171. See ADR 0154.
