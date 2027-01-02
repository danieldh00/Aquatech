# Runbook: aquatechservice.nl from its own containers to the Hub (ADR 0196, Melding: TAK-0635)
Server tasks 0031 (take over) and 0032 (remove the old containers). Nothing is retyped or copied by hand, and no data is on a disk or screen on
the way. **The switch, the real requests and the removal wait for the approval of the owner.**

## Before
- The live website runs a release with `website:exporteren` and `website:aanvragen-exporteren`, and the Hub a release with 0031.
- The production Hub runs (`aquatech-servertaken productie`, `docs/vps-develop.md`), with its mail connection: the contact form sends its mails from there.
- The open tasks of the fixed command are done on both stacks (`sudo TASKS_REF=<commit> aquatech-servertaken`): they bring the memory limits, the
  volume and the way out to Google and Clarity that the website needs.
- No change in the admin of the old website between the last take-over and the switch.
- `<commit>` is the full commit (40 characters) of the Hub release on master, the same one in every command, never one of develop.

## Test site (apps01)
Host task 047 in the fixed command takes over the test site. Then switch its address (below) and try everything there first.

## Live (VPS)
1. `sudo STACK=hub-prod TASKS_REF=<commit> aquatech-servertaken taak 0031`. Takes over content, images, settings, keys and all figures, shows the website from
   the Hub as well, and compares every page of the sitemap. Visitors stay at the old containers. Any difference: not switching.
   Then once `sudo STACK=hub-prod TASKS_REF=<commit> aquatech-servertaken taak 0031 --aanvragen`: with the whole history in, the round of step 4 is short. A long
   round after the switch would keep a visitor who sends the contact form waiting.
2. Cloudflare, within minutes of step 1 (what visitors do in between only counts at the old site): note the old values, add
   `aquatechservice.nl` and `www.aquatechservice.nl` with `http://hub-web:8080` to the tunnel of hub-prod, and point both DNS records to that tunnel.
   Way back: the old DNS records; the old containers still run.
3. Check from outside: the home page, a service, a place page, the contact form, `/login` (goes to the Hub) and `/sitemap.xml`.
4. VPS task 018 (or by hand `sudo STACK=hub-prod TASKS_REF=<commit> aquatech-servertaken taak 0031 --aanvragen`). Every request of the old website with its photo, also what came in during the switch;
   each one once. Older than 30 days, from the old CMS or from the archive: comes in as Afgehandeld, so the Hub keeps it for 12 more months.
5. The status monitor of the owner: take the monitor of the website off. Its `/health` is gone with the old containers; that of the production Hub
   covers the website too. A monitor that only looks whether the home page answers can stay.
6. In the Hub: Website > Instellingen shows the connections as made, and Websitecijfers the figures of before the switch.

## After
- A few quiet days later: `sudo STACK=hub-prod TASKS_REF=<commit> aquatech-servertaken taak 0032 --stoppen`. Refuses as long as visitors do not come to the Hub, takes over the
  last requests, makes a last back-up and removes the containers. The data stays for 30 days; way back: the top of 0032.
- At least 30 days later: `sudo STACK=hub-prod TASKS_REF=<commit> aquatech-servertaken taak 0032 --verwijderen` removes its data, keys and back-ups for good.
- Still to do by then: the nightly copy of the live back-ups on the Proxmox host (`aquatechservice-kopie.timer`) with its copies, the old tunnel in
  Cloudflare, and `PUT /api/site-figures/aquatechservice` with the token of the website in the Hub.
- From the first change in the Hub `website:inlezen` refuses, so 0031 cannot overwrite that work. Once visitors come to the Hub, 0031 refuses too (its visits are counted there); `--aanvragen` and `--vergelijken` still work.
