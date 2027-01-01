# Website aquatechservice.nl in the Hub
Content, images, settings, keys and figures of the website, taken over from its own containers. The Hub can show it on its own addresses; the website still serves itself until the switch. Managed in Aquatechservice > Website. Being built in parts. Melding: TAK-0635.
Where: backend/app/Domains/Website/, backend/routes/website.php, frontend/src/website/, frontend/src/views/website/, frontend/src/page-builder/, frontend/website-assets/, ops/docker/web/templates/website.conf.template
ADR: 0196

- Tables: `site_*` (migration 0694), except `site_figures` (site-figures.md). `old_id` = the number of the row on the website. Lists never read `site_files.data`.
- `php artisan website:inlezen` reads `website:exporteren` of the website from stdin: replaces everything in those tables, all or nothing, then compares a checksum per table with the website. The columns are in `Transfer/WebsiteTables.php`; the website has the same list in `App\Domains\Transfer\TransferExport`.
- A setting with `secret` is encrypted with the key of this Hub. The audit log gets only the numbers of rows (`website.imported`).
- Images: only JPEG, PNG, WebP and GIF by their content, under `images/`.
- Shown on the names in `WEBSITE_HOSTS` (stack `.env`, a space in between; empty = off). `WebsiteAddress` decides per request; nginx has a `server` of its own for them. Only aquatechservice.nl itself is for search engines and measures visitors, every other name is noindex.
- `/login` of the website goes to the Hub.
- Contact and quote form (`Forms/`): `POST /contact/vraag/indienen` stores an aanvraag (site `aquatechservice`, with `source` and `campaign` of the visit) and its photo at once; then two mails go through the queue: everything to the recipients in the settings of the website, and the fixed text of the settings to the visitor. Without mail or recipients the aanvraag is there all the same. Limits: 5 per visitor in 10 minutes, 300 per hour together, 60 photos and 60 confirmations per hour; Turnstile when both keys are filled in. `GET /contact/adres` finds the address of a postcode.
- Page cache (`Pages/PageCache.php`): files in store `website`, cleared by every save of a model in `Website/Models` and by `website:inlezen`. A kept page does no query. Header `X-Page-Cache: hit|miss|bypass`.
- Uploaded images come from `site_files` (`Pages/ImageController.php`), the ones of the old site from `frontend/website-assets/storage/`.
- Build: `npm run build-website`. `dist-website/` goes into the web image, its `manifest.json` and `website.mjs` (loaded by `src/shop/ssr.ts` for every page that is not `Shop/…`) into the app image. Keep the white space and attribute order of the templates: they are the markup of the old site.
- Tests: `tests/Concerns/WithWebsite.php` puts the public content of `tests/Fixtures/website/` in the database. A new public address needs a test in `WebsiteAbuseTest`.
- Rights: `website.inzien`, `website.bewerken`, `website.volledig` (delete). They do not depend on the webshop module.
- Admin (`Admin/`): one class per kind in `Admin/Kinds/` gives the columns, fields and rules; the screens `ContentList.vue` and `ContentForm.vue` draw what the server says. A new field or kind is only such a class. A stored text that nobody changed is saved exactly as it was. A page is never deleted, the rest goes to the archive of the website (`site_deleted_items`).
- Nothing can be added before the take-over (409 `no_website`). After the first real change `website:inlezen` refuses, except with `--overschrijven` (`WebsiteImport::lock()`; the service provider listens to the models).
- Images (`Images/`): uploads are checked by content, lose their metadata (place, device) and go into `site_files`.
- Page builder (`Builder/`): a layout per page with a draft, a published and a previous version. `frontend/src/page-builder/` is the shared editor; `views/website/builder/` has the blocks of the site and `views/webshop/inhoud/live/` those of the shop. A new block: `Builder/` (rules and `BuiltPage`), `site-blocks.ts`, `website/components/BlockBody.vue`; `WebsiteBuilderTest` compares both lists.
- The app draws the site's own components in a frame with `/css/`, `/fonts/` and `/img/` of the website, which nginx also serves on the address of the Hub. The CSP of the app ignores style attributes, so `stored-styles.ts` sets them by script.
