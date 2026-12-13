# ops/CLAUDE.md

Docker setup and server work for the new stack (Laravel + Vue behind nginx), next to the old app.
Instructions for the admin: `ops/README.md`. The old app lives in `deploy/apps01/`; that folder is not
part of this work.

## Rules

- **No hostnames, IP addresses, tokens or secrets** in this folder: the repo is public. Use placeholders
  (`<host>`). Everything that differs per server lives in `<stackmap>/.env` and `<stackmap>/secrets/` on the server.
- Claude never runs commands on the server. Server work = a numbered, idempotent server task
  `servertaken/NNNN-name.sh` (four digits, header with Doel/Gebruik/Vereist/Idempotent/Terugdraaien), which the
  admin runs from a fixed commit SHA, plus a line in the checklist of `README.md` and a test
  in `servertaken/tests/` (mocked `docker`).
- Phase 0: nothing is installed in production. Backups, timers and the tunnel are under *Nog niet*.
- **Exceptions at the switchover** (decision Daniël 2026-12-12, ADR 0095): `0003-proef-verversen.sh` reads production
  (only `pg_dump`) and `0004-overstap.sh` does the switchover on the same server: only that task gives `app_migrate`
  read access to schema `aquatech` (+ `BYPASSRLS`, for the takeover), installs `pg-backup.sh` and
  `compose.shop-api.yml` in the folder of the old app and restarts the container `aquatech`. Nothing else on the old app.
- Never touch the old app: no change in `deploy/`, never start, stop or clean up a container, network or volume of project
  `aquatech` (no `docker image prune` either). Stack names are `hub-test` and
  `hub-prod`; a service or alias is never named `aquatech` or `postgres`.
- nginx (`docker/web/`): responses of the old app get no headers and are not modified. A screen
  to the SPA = one line in `spa-routes.conf`. `add_header` in a `location` replaces inherited headers:
  use `spa-headers.conf`.
- PostgreSQL only. Laravel uses its own schema `hub` with role `app` (DML only); only `migrate`
  uses `app_migrate` (DDL). Never rights on schema `aquatech`.
- Migrations are backward compatible with the previous image (add first, remove later), so
  rolling back images is always possible.
- Base images pinned by digest. Containers run as non-root, `read_only`, `cap_drop: [ALL]`,
  `no-new-privileges` (exception: `db`, see `compose.db.yaml`). No ports on the host.
- Script comments and docs in English (since 2026-12-13; existing Dutch docs are translated when touched). No model names.
- After a change: `bash -n` on every script, `bash ops/servertaken/tests/*.test.sh`, and for compose,
  Dockerfiles or nginx also `ops/smoke-test.sh <app-image> <web-image>`.
