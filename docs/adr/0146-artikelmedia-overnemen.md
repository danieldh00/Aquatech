# ADR 0146: Take article pictures and PDFs over from the old app

Status: accepted (2026-12-14)

## Context
`artikelen:import-oud` (ADR 0042) only counted the pictures (`item_images`) and PDFs (`item_documents`) of the old app
(`images_skipped`, `documents_skipped`): they are sealed with the old master key, so the advice was to upload them again.
On the proef environment the webshop therefore showed no product photos, while the old shop has them. Uploading some
hundreds of photos by hand before the switch-over is not acceptable.

## Decision
- New take-over step `artikelmedia:import-oud --auto` (`Articles\Media\LegacyArticleMediaImport`), right after the
  articles in `entrypoint.sh` and `Status\Takeover::STEPS`, outcome in the internal setting `articleMediaImport`.
- The old bytes are opened with `LEGACY_MASTER_KEY_FILE` (same `f1` format and HKDF key as work-order and melding photos,
  contexts `<tenant>:artikel-afbeelding:<id>`, `<tenant>:artikel-afbeelding-klein:<id>`, `<tenant>:artikel-pdf:<id>`)
  and stored through the normal checks of this app (`ArticleMedia::setImage`, `PdfCheck`), encrypted with the app key.
- The old app shared one picture between articles (`stock_items.image_id`); here every article gets its own copy.
- A PDF keeps its `public` flag. Without the key everything waits and the next start tries again; an article that already
  has a picture here keeps it, a PDF with the same content is never added twice. Manual fallback with `--sleutelbestand`
  and `--dry-run`.

## Consequences
- Pictures and PDFs need the old master key on the server; the proef and cutover setups already mount it for mail,
  settings and photos.
