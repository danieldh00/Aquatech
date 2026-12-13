# Stand 2026-12-13: webshop content API (part A of 3)

## Done
- Tables `shop_content` and `shop_images`, `ContentSanitizer` (port of the hub rules, parity test against the hub code),
  `ShopContent` and `ShopImages` services, admin API `/api/webshop/content`, shop read routes `/api/shop/content` and
  `/api/shop/content/images/{id}` (ADR 0138).
- Takeover step `webshop-inhoud` (`webshop-inhoud:import-oud --auto` in the entrypoint).
- Node shop in API mode reads the content from the API (`hub/backend/src/webshop/api-shop-content.js`).

## Next
- Part B: SPA Beheer > Webshop-inhoud (blocks, pages, pictures), pixel-equal to the old screen.
- Part C: menu tree editor, including categories not yet placed.
