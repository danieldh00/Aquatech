# ADR 0190: An update starts next to the running version

**Status:** accepted · **Date:** 2026-12-31 · **Extends:** ADR 0155 (edge), ADR 0147 (updates from the app) · Melding: TAK-0624

## Context
Every update replaced `app`, `ssr`, `web` and `uitgang` in place. For some seconds visitors of the shop got the maintenance page of
ADR 0155, a payment or address check could fail, and PHP-FPM killed requests that were running. The Hub and the new shop are one
application, so work on the Hub was noticed in the shop (Daniël 2026-12-31: an update of one part must not be noticed on the others).

## Decision
- **Two sets.** `app`, `ssr` and `web` belong to set `a` or `b` (`HUB_SLOT`). Their network names end in it (`hub-php-a`, `hub-ssr-a`,
  `hub-origin-a`), so a page never reaches the PHP or the page renderer of another version, and files of the SPA always come from
  the version that made the page.
- **One switch.** `hub-edge` looks for the file `<stack>/edge/b` at every request: present is set b, absent is set a. No reload, no
  shared name with two addresses behind it (that would give visitors a mix of both versions for some seconds).
- **Order** (`ops/servertaken/switch-lib.sh`, used by 0002): stop `queue` and `scheduler`; migrations; start the new set and a new
  `uitgang` next to the old; compare pages (`/`, a product, a category, sign-in, the app) with the running version; start `queue` and
  `scheduler`; switch; check through the edge; then the old set finishes its requests and goes. Every failure before the last check
  removes the new containers and leaves the running ones untouched.
- **Requests finish.** `process_control_timeout` in PHP-FPM and a `stop_grace_period` of 250 s, as long as the longest request.
- **`hub-edge`, `uitgang` and `tunnel`** are replaced start-first too, only when their own settings changed.
- **Migrations** run while the previous version serves visitors. They already had to be compatible with it (ops/CLAUDE.md); now
  `lock_timeout` (5 s) keeps a migration that waits for a busy table from holding up every visitor, and 0002 tries it 6 times and otherwise waits for
  the next round.
- **Measured, not assumed:** during the update a small container asks for a page through the edge twice a second. The seconds without
  an answer are shown in Beheer > Systeem > Updates.
- Compiled views are in `/tmp` of each container instead of on the shared volume, where two versions would use each other's.

## Alternatives
- Separate containers for the shop: it is the same application and database, so a second copy of everything, without solving the update.
- Two containers behind one Docker name (as aquatechservice.nl does): simpler, but the versions mix for some seconds, and the app
  then asks one version for files that only the other one has.
- Reloading the edge with another address: works, but closes idle connections of the tunnel; the file does not.

## Consequences
- About 140 MB more memory for a minute or two when it is quiet (measured), more when it is busy, 832 MB at most. Below 500 MB free the update waits for the next round.
- A page that works in the running version and on purpose no longer gives 200 in the new one stops the update: change such an address
  in two releases, or let the old address redirect in the release after.
- Not covered: a new version of PostgreSQL or a change in its settings restarts the database (seconds), and so does a restore.
- The first update with this method needs the new server files (server task 046 on apps01, 013 on the VPS). Until then the old
  method keeps working with new images. That first switch is start-first as well.
