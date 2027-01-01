# Website aquatechservice.nl in the Hub
Content, images, settings, keys and figures of the website, taken over from its own containers. Being built in parts; the website still serves itself. Melding: TAK-0635.
Where: backend/app/Domains/Website/
ADR: 0196

- Tables: `site_*` (migration 0694), except `site_figures` (site-figures.md). `old_id` = the number of the row on the website. Lists never read `site_files.data`.
- `php artisan website:inlezen` reads `website:exporteren` of the website from stdin: replaces everything in those tables, all or nothing, then compares a checksum per table with the website. The columns are in `Transfer/WebsiteTables.php`; the website has the same list in `App\Domains\Transfer\TransferExport`.
- A setting with `secret` is encrypted with the key of this Hub. The audit log gets only the numbers of rows (`website.imported`).
- Images: only JPEG, PNG, WebP and GIF by their content, under `images/`.
