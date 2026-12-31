# Contact page in Vue

`/contact/` is drawn by Laravel + Vue SSR (`Shop/ContactPage`). Preview at `/test/contact/` (noindex); its form posts to the real address. Same DOM, SEO and design as the old page (0 px diff at 1440 and 375, Lighthouse equal). Melding: TAK-0171. See ADR 0154.

The page data is built by Laravel (`NativeShopPages::contact`, see `webshop-paginagegevens-php.md`, Melding: TAK-0183) and the form POST by `ShopContactFormController` (TAK-0184). The old storefront and the fallback to it are gone (TAK-0201).
Question about an order (TAK-0546): the order page links to `/contact/?bestelnummer=<number>#bericht`, which fills in the number and the subject. The number is only echoed, never looked up.
A sent message becomes an aanvraag in the Hub (`inquiries.md`, ADR 0191); the mail to the company address is a notice.
