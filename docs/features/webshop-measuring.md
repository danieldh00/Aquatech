# Google en meten
Admins enter the IDs of Google Analytics, Microsoft Clarity, Google Ads and Google Tag Manager; the shop loads a service only after the visitor allows its category.
Where: Beheer > Koppelingen > Google en meten (frontend/src/views/koppelingen/GoogleMetenView.vue), switches in Beheer > Modules (`webshop-analytics`, `webshop-clarity`, `webshop-ads`, `webshop-tagmanager`), backend/app/Domains/Webshop/MeasurementSettings.php, frontend/shop-assets/analytiek.js (banner, consent, all events), `ShopPageState::csp`, `ShopCookieNotice` (cookie statement follows what is on)
ADR: 0188
Melding: TAK-0596

- Reusable: a new event goes in the page model (`data-shop-events`) or in `analytiek.js`; it reaches every service that is on. Never add a second script.
- Categories: Analytisch (Analytics, Clarity) and Marketing (Google Ads, Tag Manager). A new category is asked again; the earlier answer stays. The banner never names a service.
- Tag Manager on: the shop does not load Google Ads itself, the container does. The container must not hold Google Analytics too when its ID is filled in here.
- Purchase: only on the thank-you page of an order that is paid or on account, once per order number, amount including VAT. For Google Ads it is the conversion with the label of the settings.
- `user_data` is set to null, so Google does not look for e-mail addresses, phone numbers or addresses on the page. Tested with real tags over https (over http Google never sends them).
- Staff never get Clarity or Marketing. Pages behind a link from a mail are never measured.
- A container cannot use custom HTML or custom JavaScript: the Content-Security-Policy refuses those.
