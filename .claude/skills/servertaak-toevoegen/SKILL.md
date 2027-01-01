---
name: servertaak-toevoegen
description: A change needs something on the server (script, unit). Add a numbered task to the fixed command on the PVE host; never a loose command in chat.
---

# Add server task

Daniël never gets a loose server command. He runs the one fixed command on the PVE host (`deploy/apps01/pve/servertaken.sh openstaand`), which runs every open task once and records it in the ledger.

1. In `deploy/apps01/pve/servertaken.sh` find the highest number in `HOST_TASK_IDS` and take the next (`NNN-short-name`). An existing id never changes.
2. Add the id to `HOST_TASK_IDS` and a function `hosttask_NNN_short_name` with a short English comment above it. Idempotent; fetch files via `fetch_task_file` at `$TASKS_REF` (fixed commit SHA, never a branch). apps01 has `PermitRootLogin no`: use `APPS01_SSH=daniel@apps01` + sudo. For the new stack the function usually runs `0001-stack-aanmaken.sh hub-prod "$TASKS_REF"` and then a script from `ops/servertaken/` (see task 033/034 and `/servertaak`).
3. Deletes nothing and can be undone? Add `<id>|<why>` to `deploy/apps01/pve/zonder-akkoord.txt`, then Claude may start it without asking (ADR 0197). In doubt: leave it out.
4. `node --test deploy/apps01/tests/servertaken-list.test.js` (every id has its function) and the test of the ops script.
5. Add `changes/<name>.md` and name the task in the PR description; tell the coordinator so Daniël hears to run the fixed command.

## For the VPS (stand-alone server, ADR 0164)

The VPS has its own fixed command, `deploy/vps/servertaken.sh`, run as root on that server. Add a line `NNN-short-name|Dutch title` to `backend/resources/servertaken/vps.txt` (the app shows it in Beheer > Systeem > Updates) and a function `vpstask_NNN_short_name` in the script. Test: `bash ops/servertaken/tests/vps-servertaken.test.sh </dev/null`. A change that both servers need gets a task in both.
