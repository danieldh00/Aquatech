# WordPress shop on the VPS

Design: ADR 0181. Script: `ops/servertaken/0024-wordpress-shop.sh`, stack: `ops/wpshop`. `<host>` is a placeholder; the repository is public.
All commands run as root on the VPS.

## Test copy
1. **Backup** in the old shop with Duplicator 5.2.0 or newer: all files and the database, no password on the archive. Download the archive
   (`.zip` or `.daf`) and `installer.php`. They hold customer data and passwords: never in this repository or a chat.
2. **Cloudflare**, after the owner's go: a new tunnel for the shop with public hostname `<test host>` → `http://wpshop-edge:8080`. Not the tunnel of the Hub.
3. **Upload** both files to the folder `wpshop` in your home directory on the VPS (WinSCP).
4. **Run the fixed command** `aquatech-servertaken` (not installed yet: the command in Beheer > Systeem > Updates or `docs/vps-develop.md` installs it). It asks for the tunnel token (starts with `eyJ`; the whole install line of Cloudflare also works) and prepares the folders.
5. **Restore** with `aquatech-servertaken taak 0024 --terugzetten`. It asks for the test address (`https://<test host>`).
6. The task ends with the login for the test copy (user `test`); behind it is the normal WordPress login.

The copy cannot send mail or start payments: checkout stops at the payment step. Updates and licence checks of plugins fail as well.

**Cloudflare error 1033** on the test address: the tunnel has no connection. Set the token again with `aquatech-servertaken taak 0024 --tunnel-token`; `--diagnose` shows its log.

**"installer.php kan deze back-up niet lezen"** with a `PHP Parse error` above it: the installer is damaged by the download. The task repairs characters
in front of `<?php` and a cut off last line itself. For anything else, take the original from the old hosting:
`wp-content/duplicator-backups/<name>_installer.php.bak` (the task accepts that name; remove the damaged `.php`).

**White page at `/wp-admin/`** (HTTP 200 with 1 byte): a file of the shop prints a character before the page starts, so the redirect to the login page is
lost. `output_buffering` in `ops/wpshop/wordpress/php.ini` catches this, as normal hosting does. A shop from before this setting gets it once with
`aquatech-servertaken taak 0024 --installeren` (the shop restarts, the data stays). `--diagnose` names the file; repair it (a blank line before
`<?php` or after `?>`), because it also damages downloads, such as `installer.php`.

## Going live (only after the owner's go)
Before the day: mail works. `--diagnose` tells whether the mail server of WP Mail SMTP can be reached from the VPS. Some providers block port 25, 465 and
587: have them opened, or use a mail service on another port (SMTP2GO: 2525) or a mailer that uses HTTPS. Never the mail server of the old host.

1. Old shop in maintenance mode, wait until WooCommerce > Status > Scheduled actions has no overdue pending actions, then a **fresh** backup: orders after it are lost otherwise. Upload it to `~/wpshop`.
2. Right after the backup, switch off in the old shop what writes to other systems (stock sync, shipping labels, feeds): two shops must never do that at once.
   In this order these plugins are on in the new shop.
3. `aquatech-servertaken taak 0024 --terugzetten --live`, confirm with `live`. Without a new upload it takes the archive of the last restore.
   Visitors do not see the new shop yet; its warnings must be solved first.
4. Cloudflare, tunnel of the shop: add the shop's hostnames (with and without `www`), service `http://wpshop-edge:8080`.
5. DNS: names that follow the main name and are not proxied (`ftp`, `mail`, `smtp`) get the address of the old server, else they stop working. Then the main name
   becomes a proxied CNAME to `<tunnel id>.cfargotunnel.com`. Works within a minute. MX, SPF and DKIM stay as they are, as long as the MX does
   not point to the main name and SPF does not use `a`. A new mail service needs its own SPF and DKIM records.
6. End the maintenance mode of the new shop: it is in the backup (the restore accepts it and says so). Check a real order: payment, mail, stock.

**Back to the old server:** switch off the plugins of step 2 in the shop on the VPS, put the old DNS value of the main name back, switch them on in the old shop and end
the maintenance mode there. Orders placed on the VPS in the meantime are only
in that shop: take them over by hand. Mollie repeats a missed webhook for 26 hours.

## Daily use
- `aquatech-servertaken taak 0024 --diagnose`: containers, memory, backups, plugins that need attention.
- Backups: every night 02:50 in `/opt/aquatech-wpshop/back-ups`, newest 3. By hand `--back-up`; back with `--back-up-terugzetten <name>`; a backup of the live shop comes back as the live shop, after typing `live`.
- A copy of every night, encrypted, stands on the VM of the restore test at home; see *Copy at home* below.
- `--stoppen` when the Hub needs the memory; `--installeren` starts again.
- **New settings or a larger server:** `--installeren` from the new version. No restore, the data stays, and visitors notice nothing: WordPress is first
  tried in a container without visitors (`wpshop-proef`), then a new container starts next to the old one, which stops only after the new one answers and running requests are done (up to a minute). When the new one does not start, the old one stays.
  The new nginx also has to show a page before anything is replaced. The files of the last version that worked wait in `stack.werkend` until the new ones are accepted, so they also
  come back after a run that was cut off (at once, or at the next run). After `--stoppen` a shop that does not work with the new settings starts on the old ones.
  The names then get another number (`wpshop-wordpress-2`). The database cannot run twice on the same files, so when its
  settings change it is replaced at the end, behind the maintenance page of WordPress: about 15 seconds, with an answer 503. Pages from the page cache go on as always. Choose a quiet moment; when the
  database does not start, it goes back to the smallest size by itself.
  Never from an older version, except on purpose as the way back: that puts the old settings back.

**Updating WooCommerce:** `aquatech-servertaken taak 0028 --klein`, at a quiet moment. It brings WooCommerce to 10.3.9, the last version of its present series (security fixes, no database steps),
and switches WP File Manager off. Only from a version that was tried, and only the file with the known checksum. Order of work: full backup, maintenance page (1 to 3 minutes), copy of the database, the new
folder in place of the old one, checks behind the page, open. The checks (`ops/wpshop/update/`) compare pages, prices, stock, VAT, cart, total and payment methods with just before; what was
already broken does not stop the update, a new fault does.
- **All other free plugins:** first `--proef` (about 15 minutes, visitors notice nothing), then `--groot`. The trial runs on a copy without internet or address on the same server: the same checks, plus the text of every
  page, ten admin pages, a test order, the speed without page cache and the way back. The copy is removed. It needs 1 GB of free memory and refuses otherwise. `--groot` only starts for exactly the plugins of the trial.
  What is off or gone is skipped. Paid plugins and the theme keep their version: there is no licence for them.
- `--groot` also replaces the form in the footer (business account) by Contact Form 7 (Contact > Zakelijk account aanvragen) with the same recipient, and switches Elementor Pro off. The style is in Appearance > Customize > Additional CSS,
  between the marks `formulier-footer`. Old submissions stay in the database, but Elementor > Submissions is gone without Pro: export them first. `--terug` puts the old form and Pro back.
- Handled by the script: Stripe would switch on its new checkout form by itself, and YITH Request a Quote renamed its main file, which WordPress answers by switching the plugin off without a word.
- On a difference the script puts plugins and database back itself. Nobody could order in between, so nothing is lost.
- A page that changes by itself (random products, a counter) does not count: the script looks at it three times before the update. Amounts, stock, orders, VAT and payment methods always count.
- Every way back also lets Elementor make its style files again, and the checks ask for those files, so a page without styling does not go unnoticed.
- Cut off halfway (power, connection): run it again, it first undoes the old run. The maintenance page ends by itself after 15 minutes; if that happened, only the plugins go back and the database stays, because of new orders. When the database itself could not be put back, the shop stays closed until a next run succeeds.
- `--terug` that stops halfway keeps the shop closed: run `--terug` again, it goes on where it stopped. `--status` says which run was cut off.
- After an update WordPress fetches the Dutch texts itself, 2026-12-30 within 15 minutes; until then a new text can be English. New payment methods can appear by themselves: Stripe follows what is on in the Stripe account. Look at the checkout.
- Notice "Druco bevat verouderde kopieën" of WooCommerce templates: `content-product`, `loop/orderby`, `single-product-reviews`, and since 11.4 `loop/add-to-cart`. They keep working (what they call still exists in 11.4.2, output is escaped). No licence, so no theme update; do not edit its files.
- Way back later: `--terug`. Database and orders stay, WP File Manager stays off (switch it on under Plugins). A restore with 0024 loses the orders after that backup.
- Do not update WooCommerce or the Stripe plugin with the button in the admin: the order matters, and newer Stripe versions change the checkout by themselves.

**Error 502 now and then:** the WordPress container is out of memory, so the kernel stops an Apache worker in the middle of a request. `--diagnose` shows the
memory next to its limit; `docker inspect -f '{{.State.OOMKilled}}' <container>` says `true`. The script sets the limit to the size of the server
(at the top of 0024): 1400 MB and 4 workers on 4 GB, 2600 MB and 8 workers from 8 GB. The rule: workers x `memory_limit` (256 MB) + OPcache
(320 MB) fits in the limit; `0024.test.sh` guards it. So keep the three together when one changes. More visitors at once than workers wait for their turn. Outside this sum: Imagick, while it makes the sizes of an uploaded photo.

**Memory:** the sizes are at the top of 0024 and follow the server. From 8 GB (about 7,900 MB usable) the sum is, in MB:

| Part | Limit together | Expected at a busy moment |
|---|---|---|
| Debian and Docker | none | 600 |
| Shop: WordPress 2600, database 1024, nginx, tunnel and warm-up 192 | 3816 | 2000 (most ever: 3816) |
| Hub, test stand | 2784 | 1000 |
| Hub, production (`hub-prod`, still to start) | 2784 | 1000 |
| aquatechservice.nl | 832 | 400 |
| Update of one Hub: two versions side by side | 832 | 140 to 832 |

The second column is an estimate from the limits and the sandbox, except the 140 (measured); `--diagnose` shows the real use of all containers. Expected together about 5,800 MB, and 7,650 MB with the shop at its limit,
so it fits, but there is no room to give WordPress more. Nor would that help: 8 requests of 94 MB plus OPcache is about 1.1 GB. A build of aquatechservice.nl and an update of a Hub wait by themselves when there is too little.
When the server is full after all, the kernel stops a worker of WordPress first, then the database, and the Hub last (`oom_score_adj`).

The database did have to grow: its buffer pool was still 128 MB, and MariaDB does not use the file cache of Linux for its tables. Measured 2027-01-01 in the sandbox with 263 MB of tables and
1 CPU, the same 15 heavy visits after a warm-up: 9.1 seconds and 113,000 reads from the disk with 128 MB, 2.4 seconds and 183 reads with 512 MB. The highest use, with 28 visits at once and a dump, was 417 MB, of which 263 MB tables. How large the
tables of the real shop are was not known then: `--diagnose` and `--installeren` show it. When they fit in 128 MB the gain is small; when they outgrow 512 MB, look at the sum above first.

**Slow admin:** look in WordPress at Tools > Site Health > Info > Server. "Opcode cache" full, or its strings at 100%, means PHP compiles part of the code again at every click; visitors notice little,
because of the page cache. The sizes are in `ops/wpshop/wordpress/php.ini` and go live with `--installeren`. They count for the 1400 MB of the container, so first measure (2026-12-30, sandbox, WordPress 7.2 with 35 of the
42 active plugins in the versions of the shop, about 55 pages): 193 of the 320 MB in use, 33 of the 48 MB for strings. The rest is room for the paid plugins and the theme (estimate: at most 35 MB) and for updates, which leave their old code behind.
With a cache that is too small (128 MB, full) the average admin page took 1.26 instead of 0.77 seconds and a request up to 94 instead of 54 MB. Worst case, with a full cache and every
request at 240 MB, 12 at once: 6 workers gave 15 failed requests of 120 (14 with the old sizes), 4 workers none, also not with 30 at once. **Way back:** `--installeren` with the commit that ran before. Fewer active plugins help too.

**Two slow parts of the admin are skipped:** `ops/wpshop/wordpress/beheer.php` (must-use plugin) skips on every admin page the number of notifications of Google for WooCommerce in the menu and the
tracking script of WooCommerce Tax. Measured on the live shop (2026-12-30): 0.9 to 1.1 and 0.3 seconds of the 2.2 seconds of an empty page. The plugins stay on: VAT rates and product feed are not touched. The latest WooCommerce Tax
fetches its part in the background, so after an update of that plugin its line can go. The database took 0.1 to 0.3 seconds, so an object cache (Redis) brings little. Measure again:
the script of PR 1335 (`git show 06d96c0291dd:ops/wpshop/wordpress/meting.php`) shows per plugin and function where the time goes.

**Calm menu in the admin:** `ops/wpshop/wordpress/zijmenu.php` (must-use plugin) hides 30 of the 42 main items of the menu (2026-12-30) that are rarely needed. Nothing is switched off: a hidden page works through its
address and shows in the menu while it is open. The button *Volledig menu* under the menu shows everything; WordPress remembers that per user. The list is `WPSHOP_HIDDEN_MENU`, with the id of the item in the page
(`#adminmenu > li`), so the item of a new plugin always shows.

**Site Health without false alarms:** `ops/wpshop/wordpress/sitediagnose.php` (must-use plugin) tells WordPress about the header `X-Shop-Cache`, so it recognizes the page cache of nginx, and leaves out
"Connection Tokens" while there is no connection with WordPress.com, which was removed on purpose. Without a cache, or with a connection that breaks, the item is back. The number in the menu follows the first time somebody
opens the page. It also refuses a new registration at WordPress.com (`jetpack_pre_register`, and the request itself for the
ways that skip this filter), because the shop was registered again without a user on 2026-12-31; an existing registration has to be disconnected by hand. "Consent API" is left out while CookieYes and
`toestemming.php` are both on: it only lists plugins that did not register with that API. Check a new plugin yourself, in a clean browser without accepting.

**No error page of Cloudflare:** the Worker `wpshop-wachtpagina` (`ops/wpshop/cloudflare/wachtpagina.js`) stands in front of the shop. Everything passes unchanged. When the server or the tunnel does
not answer (502, 504, 52x, 530), it tries a visit again for 4 seconds and then shows our own page "Even geduld", which reloads itself. An order or payment is never sent twice; that page asks the
visitor to look for the confirmation first. Status 503, so search engines wait and payment providers send their message again. Errors of WordPress itself (500, maintenance) pass.
- Place or renew: upload the file through the Cloudflare API as an ES module, then route `<shop>/*` and `www.<shop>/*` to it with `request_limit_fail_open: true`, and `<shop>/wp-content/*` and `<shop>/wp-includes/*`
  (also with `www.`) without a script: static files do not count for the free limit of 100,000 requests a day. Above it the shop works as without the Worker.
- Undo: remove the routes. Nothing else changes.

**Page cache:** nginx in front of WordPress keeps pages on disk (`/opt/aquatech-wpshop/cache`, at most 1 GB) for visitors without a cart, quote list or login; the header
`X-Shop-Cache` says `HIT`, `MISS`, `EXPIRED` (made again) or `STALE` (WordPress gave an error). Everything it does not know is made for the visitor: an unknown cookie, any parameter that is not from an
advertisement, cart, checkout, account, login, the APIs. The rules are in `ops/wpshop/edge/nginx.conf`, the test is `0024-paginacache.test.sh`. 
Pages stay for 8 hours, and `ops/wpshop/wordpress/paginacache.php` (a must-use plugin, visible under Plugins > Must-use) removes them when something changes:
- the stock count of a product, a review: only that page, at once;
- price, sold out, text, category, menu, theme, plugin or a setting saved by a person: everything, at once for the first change and then at most once per 5 minutes
  (30 seconds for somebody at work in the admin);
- every 10 minutes it compares all prices and sold-out states, for a plugin that writes straight into the database. A changed count written that way shows after at most 8 hours.

Cart and checkout always use the present price, and who is logged in always sees the present page. In doubt about an old page: save any setting. 8 hours is the maximum: codes of forms
in a page are valid for at least 12 hours. A new plugin that shows something personal in a page needs its cookie to be unknown here, or its page in the list. To see a change at once: log in.
`--installeren` empties the cache after the new containers answer, so new settings show at once.

One page serves all countries: this shop does not look at the country of a visitor. When somebody ever sets WooCommerce > Settings > General > Default customer location to geolocate, the country
has to come back in the key (`proxy_cache_key`) first.

**Filling the page cache:** the service `voorverwarmen` (live shop only, `ops/wpshop/edge/voorverwarmen.sh`) looks once a minute whether everything was emptied (`last` in `cache/wijzigingen.json`) and then asks for the home page, pages, categories and products
from the sitemaps, first as a phone and then as a computer. One page at a time with a second of rest, and it waits while the server is busy. About 1,000 pages, so after everything was emptied the last product is ready after roughly an
hour. Every 15 minutes it looks for single pages that are missing. `docker logs wpshop-voorverwarmen-1` shows its rounds. Stop it with `docker stop`: the shop works the same, only the first visitor of a page waits.
After the way back to a version without this service it keeps running until `docker rm -f wpshop-voorverwarmen-1`; that does no harm.

**The tunnel stays:** `--installeren` replaces the tunnel container only when its settings changed or it has no connection, because every visit goes through it. `--tunnel-token` always starts it again.

**Clicks that did nothing:** `ops/wpshop/wordpress/bezoek.php` (also a must-use plugin) switches off the loading screen of the theme, which lay over every page until the images were in,
and puts the store notice of WooCommerce above the header instead of over the logo, cart and menu. The text of the notice, or no notice at all: WooCommerce > Settings or Appearance > Customize.

The notice is in its place from the first moment; WooCommerce showed it with a script, which pushed the whole page down.

On a product card the price, the stock and the space around them open the product, like the photo and the name. The WhatsApp button lies behind the cookie banner until a choice is made; it lay over "Alles afwijzen".

**Measuring after consent:** `ops/wpshop/wordpress/toestemming.php` (must-use plugin) holds back Google (Site Kit, Google Ads, Tag Manager), Clarity and Leadinfo until a visitor accepts cookies in the banner of CookieYes.
Nothing goes to them before the choice, and every page is 0.5 to 0.7 MB lighter until then. Who refuses or does not choose is not in the figures (owner, 2026-12-30), so visitors in Analytics and Clarity drop from the day this is live.
- CookieYes does the holding back; this plugin gives it the list of addresses. Google and Clarity follow the category `analytics`, Leadinfo `advertisement`. What Google may do for advertisements follows from that choice.
- **A new service that measures (a pixel, a chat with tracking): add its address to the list in this file.** A tag inside Tag Manager needs nothing: Tag Manager itself waits.
- Elementor 4.4 switches off that WordPress collects the finished page (`wp_should_output_buffer_template_for_enhancement`), and then nothing in this section, "Lighter pages" and "The first screen sooner"
  works. This plugin puts it on again for pages that need it. Check after every update of plugins: the source of a page has no `<script ... src="https://www.googletagmanager.com`.
- Without CookieYes, nothing is held back. Way back: `--installeren` with the commit that ran before.

**Lighter pages:** `ops/wpshop/wordpress/snelheid.php` (must-use plugin) works on the product, category and shop pages, the home page and ordinary pages. Cart, checkout and account stay as they are.
- Photos (png, jpg) in the page are shown as WebP. The copy is `<photo>.webp` next to the original in `wp-content/uploads`, made at the first page that shows the photo (at most 1.5 seconds per page, the next
  page goes on). An empty copy means: keep the original (broken, turned, for print, over 7 million pixels, or not smaller). Replace or delete a photo in WordPress and the copy follows. Links, previews for social media
  and product feeds keep the original.
- Background photos set in Elementor are in a small stylesheet per page (`uploads/elementor/css/post-<number>.css`). A stylesheet with a photo goes into the page itself, with the WebP copy; the photo in the footer loads when the rest is there.
- Phones get no zoom that follows the mouse, because it fetched the original photo. A tap on the photo opens it large.
- No product page loads Stripe while the button of Apple Pay and Google Pay is off there (WooCommerce > Settings > Payments > Stripe, express checkout; off since 2026-12-31). Cart and checkout keep it.
- A sold-out product does not load Stripe (1.8 MB): there is no button for Apple Pay or Google Pay on it.
- Slider Revolution is not loaded there, because no slider is in use. **To use a slider there again, first remove `wpshop_skip_slider` from this file.**
- Way back: `--installeren` with the commit that ran before. The copies then stay unused; `find <uploads> -name '*.png.webp' -o -name '*.jp*g.webp'` lists them.

**The first screen sooner:** `ops/wpshop/wordpress/eerstebeeld.php` (must-use plugin) changes the finished page; theme and plugins stay as they are.
- The cookie banner is shown at the start of the page instead of after all scripts. What it does stays the same.
- The fonts of the theme (Outfit, Playfair Display) come from `ops/wpshop/edge/lettertypen` through nginx, so nothing goes to Google Fonts. **Another font in the theme options loads from Google again** until its files are added
  here and in the plugin. Replace a file only under a new name: browsers keep it for 30 days.
- Stylesheets of what is below the first screen, and those of the icons, (`LATER` in the file) load after the rest, only on the pages of "Lighter pages". Add one only after measuring the jump of the page (layout
  shift) on a slow phone, also on the home page.
- The first photo of a product is there right away and the page no longer jumps when the photo slider starts (`PHOTOS` in the file). Slider, small photos and photo viewer work the same. After an update of
  WooCommerce or the theme: open a product with two photos on a phone, tap the second small photo, then the large one.
- Way back: `--installeren` with the commit that ran before.

**Description for Google:** `ops/wpshop/wordpress/omschrijving.php` (must-use plugin) fills the meta description where Yoast SEO has none (Melding: TAK-0619). A text in the Yoast field always wins; nothing is saved in WordPress.
- Category or tag: its own description in WooCommerce, else its name with three subcategories or the category above it. Product or message: the short text, else the long one, else a sentence with the name. Page: a sentence with its title.
- Not on page 2 and further of a category, on search results, on a page with a password, and on the demo parts of the theme.

**Accessible:** `ops/wpshop/wordpress/toegankelijk.php` (must-use plugin) changes the finished page for who zooms in, uses a screen reader or the keyboard, and gives small text enough contrast (Melding: TAK-0610, TAK-0615).
- Zooming with two fingers works again. Fields get letters of 16 px on an iPhone only, because it would otherwise zoom in by itself at every tap on a field.
- The content is marked as such (`role="main"`), the quantity field has a name, and headings have levels without gaps (`aria-level`); the size of a heading stays what it is in Elementor.
- The photo of a product or category and the surface of a banner are links without a name, next to a named link to the same page. Screen reader and Tab key skip them, mouse and finger do not.
- **Colours:** small green and grey texts, the search and filter buttons and the label "Uitverkocht" are just dark enough for the contrast rule (4.5). The logo, large headings and all other green stay as they are (owner, 2026-12-31).
  On the home page the picture boxes and category tiles are on dark blue, elsewhere on white: rules for those two name `.home` (Melding: TAK-0619).
  The style is in the head after the stylesheets of the theme; it has to stay behind them. Only the current menu item is green, so do not colour `.menu-label` in general.
- The link to the top and the filter toggle pointed to `javascript:void(0)`, which Google cannot follow. They now point to a place in the page; the script of the theme still does the work.
- Cart, account and search pages get 83 for SEO because they are not meant for Google (noindex). That is right.
- Measure with PageSpeed (`https://pagespeed.web.dev`), after an update of the theme too. Way back: `--installeren` with the commit that ran before.

**Forms without bots:** Contact Form 7 (contact page and the form for business accounts in the footer) checks visitors with Cloudflare Turnstile, which it has built in. `ops/wpshop/wordpress/formulieren.php`
(must-use plugin) makes it load only when somebody touches a form; otherwise it would load on every page. Without keys nothing changes.
- **Switch on:** first `--installeren` with this version, then Contact > Integration > Turnstile with the site key and secret key of the widget in the Cloudflare dashboard (Turnstile). The hostname of the shop has to be in that widget.
  Saving empties the page cache. Send both forms right after. **Off:** the same screen, "Remove Keys".
- What is refused is not mailed, but stays in Flamingo > Inbound Messages > Spam with the reason. Look there when a customer says that a form does not work: an ad blocker can stop Turnstile.
- When Cloudflare gives no answer or refuses our key, a form goes through without the check. The log of the WordPress container then says `Turnstile: Cloudflare gaf geen oordeel`.
- Turnstile does not wait for the cookie banner: it is there for security and only starts when somebody uses a form.
- Registration on the account page and reviews of visitors who are not signed in get the same check with the same keys. Refused there: a message on the page, and nothing is kept. Login and checkout (also an account made during the checkout) are not checked.

**Requests to the Hub:** `ops/wpshop/wordpress/aanvragen.php` (must-use plugin, Melding: TAK-0623) also passes on what visitors ask with the contact form and the form for a business account to the Hub (Aanvragen > Aquatechshop).
The mails and Flamingo stay as they are; orders and returns stay in the shop.
- **Switch on:** in the Hub Beheer > Koppelingen > Websites, make a token at Aquatechshop. In wp-admin Settings > AquaTech Hub, paste the address and the token. Saving tries them first. Then send both forms. **Off:** the same screen.
- A form is kept in the database first and goes to the Hub in the background (WP-Cron: at the next visit, and every quarter). When the Hub is away it waits here, for 45 days at most, and is removed once the Hub has it. Trying again never makes a second one.
- When one waits for more than two hours, or the Hub refuses one, the status monitor warns. The message itself is in Flamingo > Inbound Messages.
- A form with other field names than these two is only mailed: `inquiry()` in the file reads `your-name`, `your-email`, `your-subject`, `your-message` and `bedrijfsnaam`, `email`, `telefoon`, `bericht`.

**Easier ordering:** `ops/wpshop/wordpress/verkoop.php` (must-use plugin, owner's choice of 2026-12-31).
- A new visitor counts as somebody in the Netherlands, so the cart shows VAT and shipping. Before, it counted 0% VAT until the checkout. This wins from WooCommerce > Settings > General > "Default customer location". The totals of the
  checkout and of orders do not change.
- The price incl. VAT is on a line below the price excl. VAT. It uses what the plugin Tax Switch for WooCommerce puts in the page; without that plugin only the normal price shows.
- iDEAL is first at the checkout and chosen when a customer has not chosen yet. **The order of payment methods in WooCommerce counts only for the rest.**
- The form for a business account is not shown below the cart and the checkout, only on other pages.
- Home page: no empty stars. "Speciale producten" and "Uitverkoop" ("Ontdek ze!" and "OP=OP" on a phone) come back by themselves when the lists below them hold products. This follows the numbers of the columns in Elementor; when those
  columns are made anew, adjust the numbers in the file.
- Phone: the cookie button is at the bottom of the page, and WhatsApp stays above the checkout button in the cart.
- The arrow to the top stands above the WhatsApp button (Melding: TAK-0617), on a phone and a computer. Without that button it goes back to its own place.
- Way back: `--installeren` with the commit that ran before.

**Static files:** the browser of a visitor keeps css and scripts with a version in the address for 30 days, pictures and fonts for 7 days (`$keep_file` in `ops/wpshop/edge/nginx.conf`). So give a replaced picture a new
name, or it can take a week before everybody sees it. WordPress gets no cookies at an address that looks like a file (`$visitor_cookie`), so what Cloudflare stores is never made for one visitor;
an answer that WordPress itself forbids to store gets no time either. A cache rule in Cloudflare keeps images, css and scripts for 7 days. A request with an `Authorization` header always shows
`Cf-Cache-Status: BYPASS`; that says nothing about visitors. The cache statistics of the zone do.

## Tested (2026-12-28, sandbox)
A WooCommerce shop with a payment plugin, backed up with Duplicator 5.3.1: `.daf` from MariaDB as a test copy and `.zip` from MySQL 8 with `--live`. Checked:
admin login and product list in a browser, addresses inside serialized data, no way out, password, backup and restore, a damaged
archive and a shop that does not start (the previous one came back). Also a server without the PHP image, a 60 MB
upload and download through nginx (then 32 MB of memory), and `x.php/anything` below the blocked paths. On the VPS the same day: the real shop as a test copy, through its tunnel. Live since the same day. Not tested: a real payment.
Memory: 8 visitors at once with requests of about 120 MB gave 5 errors 502 in 32 requests with the first limit (640 MB, 6 workers), and none in 140 requests
(up to 25 at once) with the present sizes.
Replacing the containers from the version that was live, with a visit and a form about every half second: 125 requests, no error, longest 1.3 seconds. With a mistake in a file of the stack and then the right one: 156 requests, no error. Not tested: replacing the tunnel with a real token.
Page cache: a page of 1 second came in 2 milliseconds; four browsers at the same time (guest with a cart, two guests without, administrator) saw nothing of each other. Emptying: a changed
price, stock count, sold-out product, removed product, saved setting and a price changed with SQL showed at the next visit.
Updating WooCommerce (2026-12-30): a shop with WordPress 7.2, PHP 8.5 and 34 of the public plugins in the versions of the live shop. Good: the update, a second run, the way back, a changed total and a fatal error
(both undone), and a run that was killed halfway, also with the maintenance page already over. Not in that test: the theme, the paid plugins, a real payment.
All free plugins (2026-12-30): trial, update and way back in the same sandbox, with a stand-in for Elementor Pro and Twenty Twenty-One as theme. Pages, prices, VAT, cart and a test order the same; without page cache
1,326 ms became 1,438 ms for four pages. The new form measured against the live one in a browser at 1440 and 375 px: every field at the same place and size.

## Copy at home (ADR 0189, TAK-0608)
After the nightly backup the server puts an encrypted copy ready in `/opt/aquatech-wpshop/uitgifte`; servertaak 0029 on the VM of the restore test fetches it within the hour, to
`/var/lib/aquatech-wpshop-kopie`. Dumps stay 30 days, files 14 days. The shop warns through `/health` (`back-up-thuis`) when the newest one is older than 30 hours.
- State: `0029-wordpress-kopie-bewaren.sh --diagnose` on the VM, `taak 0024 --diagnose` on the VPS. The program is in `/usr/local/lib/aquatech-wpshop-kopie`.
- **"te weinig ruimte":** the message says how much is needed. Enlarge the disk of the VM, or choose another folder with `COPY_DIR` at `--installeren`.
- First time, or after a new master key: first `taak 0024 --installeren` on the VPS, then `0029 --installeren https://<shop>` on the VM.

**Restore from home**, on the same server or a new one:
1. On the VM: `--diagnose` names the nights, `--uitpakken <name> <folder>` makes a backup of one. Was the server taken over? Take a night from before that moment.
2. A new server first gets `taak 0024 --installeren`, with the token of the tunnel.
3. Put the folder there as `/opt/aquatech-wpshop/back-ups/<name>`, owned by root, and run `taak 0024 --back-up-terugzetten <name>`. It sets the database password of that server and the copy for home by itself. Then run `taak 0024 --installeren` once more: it makes a new token for the status monitor.
4. The page cache of plugins and the archives of Duplicator are not in the copy; the shop makes the first again.

A dump older than 14 days has no files with it: `--uitpakken` then gives only the database. Unpack the oldest night with files too and put its `site.tar.gz` in the folder of the dump.
