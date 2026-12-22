# Updates
Admins see the installed and available version, switch automatic updates and the rollout window, and start an update.
Where: frontend/src/views/UpdatesView.vue, backend/app/Domains/SystemUpdate/, ops/servertaken/0006-updaten-vanuit-de-app.sh
ADR: 0147

The Updates screen also shows the fixed servertaken command (card "Servertaken"), to run as root on the Proxmox host. On a stand-alone server (the VPS, ADR 0164) the card shows its own fixed command (deploy/vps/servertaken.sh, run on that server) and the task list with what is done: `host_tasks` in the answer, titles from backend/resources/servertaken/vps.txt (the script reads the same file), done from `update/status/host-tasks.json` (Melding: TAK-0335). Test: ops/servertaken/tests/vps-servertaken.test.sh.

During an update the tunnel origin `hub-edge` (ops/docker/edge/, ADR 0155) answers a maintenance page (503, noindex, Retry-After) instead of a Cloudflare 502.

Disk: an update needs at least 8 GB free on the Docker data disk (`require_disk` in ops/servertaken/lib.sh, `REQUIRE_DISK_MIN_GB`; an absolute bound since Melding: TAK-0311, was 20%). The screen shows the free percentage and GB from status.json (`diskFreePct`, `diskFreeGb`) and warns below 8 GB.
