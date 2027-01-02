# Updates
Admins see the installed and available version, switch automatic updates and the rollout window, and start an update.
Where: frontend/src/views/UpdatesView.vue, backend/app/Domains/SystemUpdate/, ops/servertaken/0006-updaten-vanuit-de-app.sh
ADR: 0147, 0190

The Updates screen also shows the fixed servertaken command (card "Servertaken"), to run as root on the Proxmox host. On a stand-alone server (the VPS, ADR 0164) the card shows its own fixed command (`sudo aquatech-servertaken` on that server; until a first task was done the line that also installs deploy/vps/servertaken.sh) and the task list with what is done: `host_tasks` in the answer, titles from backend/resources/servertaken/vps.txt (the script reads the same file), done from `update/status/host-tasks.json` (Melding: TAK-0335). Test: ops/servertaken/tests/vps-servertaken.test.sh.

Visitors do not notice an update (Melding: TAK-0624, ADR 0190): the new `app`, `ssr` and `web` start next to the running ones, are asked for pages, and get the visitors in one step (ops/servertaken/switch-lib.sh, file `<stack>/edge/b` read by `hub-edge`). The old ones finish their requests. A version that does not work is removed before anyone saw it. Test: ops/switch-test.sh.
When there is no working `web` at all, `hub-edge` (ops/docker/edge/, ADR 0155) answers a maintenance page (503, noindex, Retry-After) instead of a Cloudflare 502.
Memory: two versions at once need 140 MB more for a minute when it is quiet, more when it is busy; below 500 MB free the update waits for the next round (`UPDATE_MIN_MEMORY_MB`).

Disk: an update needs at least 8 GB free on the Docker data disk (`require_disk` in ops/servertaken/lib.sh, `REQUIRE_DISK_MIN_GB`; an absolute bound since Melding: TAK-0311, was 20%). The screen shows the free percentage and GB from status.json (`diskFreePct`, `diskFreeGb`) and warns below 8 GB.
Fast and safe updates (Melding: TAK-0527): `ssr` runs under an init and `queue` stops on SIGTERM, so an update no longer waits the full grace period with the app offline. An update that was cut off leaves `.update-bezig`; the next timer round finishes it, also without a new version, and `images.prev.env` keeps the last version that worked.
Downtime (Melding: TAK-0539): 0002 asks for a page through `hub-edge` twice a second during the update and writes how long that failed in `update/status/stilstand.json`; the screen shows it as "Niet bereikbaar bij de laatste update".
Go-live check (Melding: TAK-0539): `aquatech-servertaken controle` (servertaak 0025) prints one green or red line per point and changes nothing. The line "oude orderbestanden" (Melding: TAK-0695) counts the rows of `purchase_order_documents` that have their identical copy in `stock_files`; it goes away with that table.
