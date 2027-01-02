# ops/CLAUDE.md

Docker setup and server work for the stack (Laravel + Vue behind nginx). Instructions for the admin: `ops/README.md`.
The old app is gone (Melding: TAK-0201); its compose project on apps01 (`/opt/apps/aquatech`, scripts in
`deploy/apps01/`) still runs the database container, backups, WAL and the tunnel.

## Rules

- **No hostnames, IP addresses, tokens or secrets** in this folder: the repo is public (private per ADR 0159 is accepted but on hold; the rule stays either way). Use placeholders
  (`<host>`). Everything that differs per server lives in `<stackmap>/.env` and `<stackmap>/secrets/` on the server.
- Claude never runs loose commands on a server, only server tasks through the connector `servertaken` (`AGENTS.md`, *Server tasks*).
  Server work = a numbered, idempotent server task
  `servertaken/NNNN-name.sh` (four digits, header with Doel/Gebruik/Vereist/Idempotent/Terugdraaien), a line in the
  table of `README.md`, a test in `servertaken/tests/` (mocked `docker`) and a numbered task that the gate
  can start (skill `/servertaak-toevoegen`).
- Never touch the database container of project `aquatech` on apps01, its volumes, the backups, WAL or the tunnel (no
  `docker image prune` either). Stack names are `hub-test` and `hub-prod`; a service or alias is never named `aquatech` or `postgres`.
- nginx (`docker/web/`): every `/app/` path goes to the SPA, everything else to Laravel; nginx proxies to nothing else.
  `add_header` in a `location` replaces inherited headers: use `spa-headers.conf`.
- PostgreSQL only. Laravel uses its own schema `hub` with role `app` (DML only); only `migrate`
  uses `app_migrate` (DDL). Never rights on schema `aquatech`.
- Migrations are backward compatible with the previous image (add first, remove later), so
  rolling back images is always possible.
- Images work with the server files of before too: the timer brings a new image by itself, `compose.yaml` only follows with a
  server task. A new volume, variable or network needs a fallback in the image (example: `docker/web/website-kept.envsh`).
- Base images pinned by digest. Containers run as non-root, `read_only`, `cap_drop: [ALL]`,
  `no-new-privileges` (exception: `db`, see `compose.db.yaml`). No ports on the host.
- Script comments and docs in English (since 2026-12-13; existing Dutch docs are translated when touched). No model names.
- After a change: `bash -n` on every script, `bash ops/servertaken/tests/*.test.sh`, and for compose,
  Dockerfiles or nginx also `ops/smoke-test.sh <app-image> <web-image>`.
