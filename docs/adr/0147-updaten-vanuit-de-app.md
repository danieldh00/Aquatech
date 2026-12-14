# ADR 0147: Update from the new app (Beheer > Systeem > Updates)

Status: accepted (2026-12-14)

## Context
The old app had Beheer > Systeem > Updates (version, "Nu controleren", "Nu updaten", automatic updating, roll-out
window). The new app had no such screen (the inventory marked it "bewust weg"), so nobody could see which build runs
on the proef or force a check. The proef also did not appear to follow `master`.

## Decision
- Same file coupling as the old app, nothing new invented. The app has no Docker socket and no root.
  - `<stack>/update/status/` (read-only in the app, written by the host): `status.json` (current, available, channel,
    checkedAt, optional checkError) and `run.json` (state, step, version, requestId, message, automatic).
  - `<stack>/update/request/` (the only writable directory, group 82): `request.json` (`check: true` or `version`) and
    `policy.json` (`auto`, `windowEnabled|Start|End`).
- A version is a build: the short commit of the image (`APP_VERSION=0.0.0-<sha>`, `images.yml`). There are no
  release notes in the new stack, so the screen has no "Wat is er nieuw" block.
- Host side `ops/servertaken/0006-updaten-vanuit-de-app.sh`: path unit on `request.json` and a quarter-hourly timer that
  replaces the timer of 0003. It never trusts the request: no symlinks, at most 4 kB, and it installs only the build
  that `0002 --controleren` resolves itself (cosign signature as before); another build is refused. The timer installs
  only with automatic on and an open window. A failed check or roll-out is written to the status files, so the screen
  shows why (for example a missing signature) instead of nothing.
- App side `Domains/SystemUpdate` (right `beheer`, no migration): everything read from the host is cleaned; "Nu
  updaten" needs the own password and has 5 tries per 15 minutes; audit `update.*`.
- Servertaak 028 of the old app list (the list is the one exception to the frozen `hub/`) runs `0001` and `0006
  --installeren` for `hub-proef` and, when it exists, `hub-prod`.

## Consequences
- No maintenance mode (503 on writes) during a roll-out: the stack restarts in seconds and 0002 rolls back on failure.
- The old Servertaken checklist is not part of this screen; the new stack's server tasks are listed in
  `ops/servertaken/README.md`.

## Addendum: disk space (2026-12-14)

- `require_disk` (lib.sh) now runs `make_room` below 20% free: `docker image prune -f` (dangling only) and `docker builder prune -f`, with the free percentage logged before and after. Tagged images (including the `prev-<stack>` rollback tags), containers, volumes and networks are never touched.
- 0002 runs the same two prunes after every successful update, so old builds do not pile up.
- `status.json` carries `diskFreePct`; Beheer > Systeem > Updates shows it and warns below 20%.

## Addendum: request stays open (2026-12-14)

- Live symptom: "Nu controleren" stays at "De server begint zo." The cutover task (0004) only installs a timer that runs 0002 directly; the request watcher (`hub-prod-aanvraag.path`) comes from 0006 `--installeren` (task 028). Task 029 runs 028's set-up again for every existing stack and no longer stops at the first failing stack.
- 0006 `--diagnose` (read-only) prints unit state, the last log lines, the rights of `update/request` and the update mounts of the app container, so the next time the cause is in the command output.
- `disk_free_pct` no longer fails the task when the Docker data path is missing (pipefail).
