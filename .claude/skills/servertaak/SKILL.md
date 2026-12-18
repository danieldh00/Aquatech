---
name: servertaak
description: NEW stack (ops/). Record server work as a version-controlled server task in ops/servertaken/ with a checklist, instead of loose commands. To run it on the server, add a task to the fixed command with /servertaak-toevoegen.
---

# Server task (new stack)

Scripts live in `ops/servertaken/`; the fixed command on the PVE host (`deploy/apps01/pve/servertaken.sh`) runs them
through a numbered task, added with `/servertaak-toevoegen`.

Claude never runs commands on a server itself (guardrail `server-commands`). Server work becomes a
server task that the owner runs on the server from a fixed commit SHA.

1. Make `ops/servertaken/NNNN-<description>.sh` (next free number).
2. Structure of the script:
   - `#!/usr/bin/env bash` and `set -euo pipefail`
   - a header block with goal, requirements, expected duration and how to roll back
   - idempotent: running twice must do no harm
   - checks its assumptions up front (right folder, compose project, free disk space) and otherwise stops
   - logs every step readably
3. **No hostnames, IP addresses, usernames or secrets** in the script: the repo is public.
   Read them from the server environment (a file under `/etc/` or environment variables) and document which.
4. A new service in a shared Docker network never gets the name of an existing service
   (every service name is also a network alias there).
5. Add the task to the checklist in `ops/servertaken/README.md` with: number, goal, commit SHA to
   run, and the check afterwards.
6. Give the exact invocation in the PR, for example:
   `git -C /opt/<project> fetch && git -C /opt/<project> checkout <sha> && ops/servertaken/NNNN-....sh`
   Never a loose command in chat.
