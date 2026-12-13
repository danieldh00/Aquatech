---
name: servertaak-toevoegen
description: A change needs something on the server (script, unit). Add a numbered server task; never a loose command in chat.
---

# Add server task

Daniël never gets a loose server command. He runs the one fixed command on the PVE host; the task shows as a checklist in Beheer > Systeem > Updates.

1. In `hub/backend/src/platform/host-tasks.js` (`HOST_TASKS`) find the highest sequence number and take the next (`NNN-short-name`). An existing id never changes.
2. Add to `HOST_TASKS`: `id`, `title`, `description` (same field names as the existing lines), `addedAt` (today).
3. In `deploy/apps01/pve/servertaken.sh`: the same id in `HOST_TASK_IDS` and a function `hosttask_NNN_short_name`. Idempotent; fetch files via `fetch_task_file` at `$TASKS_REF` (fixed commit SHA, never a branch). apps01 has `PermitRootLogin no`: use `APPS01_SSH=daniel@apps01` + sudo.
4. `cd hub/backend && node --test test/host-tasks.test.js` (guards that app list and script are equal).
5. Add `changes/<name>.md` and name the task in the PR description.
