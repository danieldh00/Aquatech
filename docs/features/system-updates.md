# Updates
Admins see the installed and available version, switch automatic updates and the rollout window, and start an update.
Where: frontend/src/views/UpdatesView.vue, backend/app/Domains/SystemUpdate/, ops/servertaken/0006-updaten-vanuit-de-app.sh
ADR: 0147

The Updates screen also shows the fixed servertaken command (card "Servertaken"), to run as root on the Proxmox host.

During an update the tunnel origin `hub-edge` (ops/docker/edge/, ADR 0155) answers a maintenance page (503, noindex, Retry-After) instead of a Cloudflare 502.
