# ADR 0196: The Hub holds, manages and serves aquatechservice.nl

**Status:** accepted · **Date:** 2027-01-01 · **Extends:** ADR 0190 (updates without interruption), ADR 0192 (production Hub) · **Replaces in the end:** ADR 0195 · Melding: TAK-0635

## Context
aquatechservice.nl is an application of its own: Laravel, Vue with Inertia SSR and PostgreSQL in four containers, with its own admin, page
builder, keys and back-ups. The owner wants everything of the website managed in the Hub, all its data and keys moved without anybody
retyping something, and the old containers gone. The website uses the same stack as the Hub, and its page builder came from the shop's.

## Decision
1. **The Hub's own containers serve the website**, by the name in the address. ADR 0190 already starts an update next to the running
   version, so visitors do not notice one. A page cache in front keeps ordinary pages readable during a short failure of the database.
   The names are in `WEBSITE_HOSTS` of the stack; empty means that this Hub does not show the website. On those names nothing of the Hub or
   the shop answers, and the other way round. Website pages have PHP workers of their own, so neither side waits for a busy other one.
   The pages keep the markup, the CSS and the libraries of the old site (jQuery, Slick, Lightbox, Font Awesome, animate.css), because the
   site must look and work the same; they are a build of their own, so the Hub and the shop do not load any of it.
2. **Own tables with `site_` in front**, following the rules of the Hub (uuid, tenant, row-level security, times in UTC). `old_id` is the number on
   the website. The content does not go into the tables of the shop: the module Webshop is off in production (ADR 0192), and the pages
   have other fields. Uploaded images are in the database, like the other pictures of the Hub, so the back-up covers them; they are
   not encrypted, because everybody can see them.
3. **Taking over is a pipe between two containers.** `website:exporteren` of the website writes rows, images and decrypted keys to
   stdout, `website:inlezen` of the Hub encrypts the keys with its own key. Nothing is written to disk or shown. Both refuse what they do not know.
4. **It checks itself.** After storing, the Hub reads every row back from its database in the form the website sent it, opens every key and
   takes the hash of every image. The checksum per table must be the one of the website, otherwise nothing changes. It can be run again and
   then replaces everything, so it can be tried as often as needed before the switch.
5. **What does not come along:** the accounts of the website's admin (people sign in to the Hub), its link to the Hub and its own update
   settings. What visitors asked goes to Aanvragen, in a step of its own: each request once, by its key, so it can run again after the switch.
6. **One page builder** for shop and website, not tied to the module Webshop, with the blocks each part may use.
7. **The old containers go last**: after a checked take-over, a back-up and the owner's approval, because it cannot be undone.

## Order
Tables and take-over; the public pages from the Hub; the admin and the page builder; aanvragen, figures, links and background work; the
switch of the address; removing the old stack (db, app, ssr, web, then its tunnel).

## Alternatives
- The website keeps its containers and the Hub manages it over an API: nothing to move, but two databases, two sets of keys and back-ups
  and four containers stay, which is what the owner wants to end.
- A small container that only serves a copy of the pages: the forms, address search and counting still need an application behind it.
- Copying the database files: other ids, no tenant, and keys that the Hub cannot open.

## Consequences
- A Hub that shows the website counts its visitors itself, from the tables with the history (this ends ADR 0195 there). The report that the
  website sends stays possible until the old containers are gone.
- From the moment content is changed in the Hub, the take-over must refuse to run: it would overwrite that work. That lock comes with the admin.
- A new column on the website needs a change on both sides; a test in each repository fails until it is in the list.
- Hub and website then share one database: a failure that lasts longer than the page cache covers is noticed on both.
