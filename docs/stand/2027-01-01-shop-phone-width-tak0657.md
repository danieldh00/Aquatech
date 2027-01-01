# Webshop never wider than a phone (TAK-0657)

- Causes, each fixed where it was: long words without a break (file names, titles, codes), flex and grid items that could not shrink, a file field on the order page, and the button "Wijzig" in the cart that the script hid but the styles still showed.
- No `overflow: hidden` on the page: that would only hide the next mistake.
- `frontend/e2e/shop-width.spec.ts` draws every page type from the recorded view models with the real SSR server, at 360 and 390 px, as recorded and with a word of 150 characters in every text. Without the fix 14 of its 22 tests fail.
- The screens were compared before and after at 375 and 1440 px. Only the cart, the order page with a packing slip upload and the price tables on a phone look different.
- Nothing to do for the owner.
