# ADR 0164: Stand-alone develop stack on the VPS (first step of the move)

Status: accepted (2026-12-21). Decision of Daniël, 2026-12-21: prepare the move to the VPS, starting with a Docker
environment on a develop hostname. Does not reverse ADR 0003 (no staging on apps01): this is the first stack on the
new server, not a second stack on apps01.

## Context
Production runs on apps01 (stack `hub-prod`, existing PostgreSQL, existing Cloudflare tunnel). The VPS is empty: no
Docker, no tunnel, no database. `ops/` already knows a stand-alone stack (`hub-test`, `DB_MODE=eigen`: own
`postgres:17`, roles and schema made at first start) but no way to bring visitors in without apps01's tunnel.

## Decision
1. The VPS runs `hub-test` with `DB_MODE=eigen`, following `master` (`IMAGE_CHANNEL=master`), reachable at a develop
   hostname. Later the same layout, with `hub-prod` and `IMAGE_CHANNEL=stable`, becomes production on the VPS.
2. Entrance = a Cloudflare Tunnel container inside the stack (`ops/compose.tunnel.yaml`, `INGRESS=cloudflared` in
   `.env`). Same pattern as apps01, so Cloudflare keeps terminating TLS and sending `CF-Connecting-IP` (the health API
   limit and shop logging rely on it); the VPS publishes no port and its firewall lets only SSH in. The public hostname
   of the tunnel points to `http://hub-web:8080` (the edge, ADR 0155). The token lives in `secrets/tunnel_token` only.
3. `0015-vps-voorbereiden.sh` prepares a bare Debian/Ubuntu VPS (Docker, cosign at the version of host task 011,
   ufw, unattended-upgrades, swap on a small machine, quarter-hour update timer for `hub-test`). It refuses to run on
   apps01. It is run directly on the VPS from a fixed commit SHA: there is no Proxmox host to carry a numbered host task.
   Amended 2026-12-22 (Melding: TAK-0335): the VPS has its own fixed command with numbered tasks and a ledger,
   `deploy/vps/servertaken.sh`; loose commands are no longer needed.
4. The develop stack gets no real mail (`MAIL_MAILER=log`, or `MAIL_ALWAYS_TO` once Graph is configured), is
   `noindex` like the rest until go-live, and holds test data only (amended by ADR 0166: a 1-to-1 production copy is allowed on Daniël's decision). No production data is copied until the cutover plan
   exists (separate decision; the restore path is `0009 --noodherstel`).

## Consequences
- Nothing on apps01 changes. `INGRESS` is absent or `none` there, so `compose()` adds no file.
- Memory budget: the stack idles near 640 MiB; a 4 GB VPS leaves room for the database and a migration.
- Open for the production move: backups and WAL on the VPS (0005/0007/0009 are written for apps01's layout), Drive
  copy, and the DNS switch. Not part of this step.
