# VPS develop environment prepared (decision Daniël 2026-12-21)

1. **What is there:** `ops/compose.tunnel.yaml` (own Cloudflare Tunnel container, `INGRESS=cloudflared`), `0001` takes
   `INGRESS`, `lib.sh compose()` adds the file, servertaak `0015-vps-voorbereiden.sh` (Docker, cosign, ufw, swap,
   unattended-upgrades, update timer), runbook `docs/vps-develop.md`, ADR 0164. Tests: `0001`, `0015`; compose config
   checked with `docker compose config`.
2. **What not:** no production data, no backups/WAL on the VPS, no DNS switch, nothing on apps01. Not run on a real VPS yet.
3. **Builder's choices:** tunnel instead of Caddy/Let's Encrypt (Cloudflare stays in front, `CF-Connecting-IP`, no open
   port); develop stack follows `master`; run on the VPS directly from a SHA (no Proxmox host there).
4. **Manual work for the owner:** follow `docs/vps-develop.md` (tunnel + token in Cloudflare, VPS access, three commands).
