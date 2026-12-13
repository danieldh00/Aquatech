# 0138 Webshop content (blocks, menu, pages, pictures) in the new stack

Status: accepted (2026-12-13)

## Context
The old app keeps the editable webshop content in `shop_content` (keys `site`, `menu`, `page:<slug>`, each with a draft,
published and previous version) and the uploaded pictures encrypted in `shop_images` (`hub/backend/src/webshop/shop-content.js`).
Beheer > Webshop-inhoud edits it; the Node shop reads it. Nothing of this existed in the Laravel API, so in API mode the shop
fell back to its built-in defaults.

## Decision
- Two tables in the webshop block: `shop_content` (migration 0546; jsonb `draft|published|previous`, a check on the key) and
  `shop_images` (0547; data encrypted with the app key, `mime` limited to JPEG, PNG and WebP). Same ids as the old app, so the
  `media:<uuid>` references in the content keep working; `asset:<name>` references the shop's own files and is kept.
- `ContentSanitizer` is a line-by-line port of `normalizeSite`, `normalizeTree`, `normalizePage`/page blocks and the
  `sanitizeHtml` whitelist. A unit test runs the old JavaScript sanitizer on the same input and demands identical output, so
  both sides stay in step. Everything is sanitized again on every save, on import and when the shop reads it.
- Draft/publish/discard/revert as in the old app: saving touches only the draft; publishing moves published to previous;
  revert swaps them back; discarding a never-published page removes it. Limits stay: 30 pages, 600 menu nodes, depth 6,
  40 blocks per page, 100 kB HTML, 100 pictures of at most 4 MB (checked on content with `ImageCleaner`, metadata stripped).
  A picture that is still referenced in any version cannot be deleted (409 `in_use`).
- Admin API under `/api/webshop/content` (right `beheer`, audit `webshop.content_*`, `webshop.image_*`); upload is multipart
  (`image`) with its own limit of 30 per minute. Pictures are served with `Content-Security-Policy: default-src 'none'; sandbox`
  and `nosniff`.
- The Node shop reads `GET /api/shop/content` (shop key, `?preview=1` for the draft, no-store) and
  `GET /api/shop/content/images/{id}`, keeps the content in memory (30 s published, 2 s preview) and re-normalizes it with its
  own functions. Without content it shows the same defaults as before; those defaults are generated once from the hub code
  into `backend/resources/webshop/shop-content-defaults.json` (`scripts/omzetting/shop-content-defaults.mjs`) so the API
  can show them in Beheer.
- Takeover step `webshop-inhoud` (`webshop-inhoud:import-oud --auto`, entrypoint, setting `shopContentImport`): parts with all
  three versions (re-sanitized; an invalid version is dropped and counted), pictures with the same id. Without
  `LEGACY_MASTER_KEY_FILE` the step waits and runs again on the next start. Existing keys are never overwritten.

## Consequences
- A change to the content rules must be made on both sides until the hub shop is gone; the parity test fails otherwise.
- The SPA screens (blocks/pages/pictures and the menu tree editor) follow in separate PRs.
