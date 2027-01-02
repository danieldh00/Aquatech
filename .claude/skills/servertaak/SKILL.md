---
name: servertaak
description: Record server work as a version-controlled server task in ops/servertaken/ with a checklist, instead of loose commands. To run it on the server, add a numbered task with /servertaak-toevoegen.
---

# Server task

Scripts live in `ops/servertaken/` and run through a numbered task, added with `/servertaak-toevoegen`. Claude starts that
task through the connector `servertaken` (`AGENTS.md`, *Server tasks*), never with a loose command on a server (guardrail
`server-commands`).

1. Make `ops/servertaken/NNNN-<description>.sh` (next free number).
2. Structure of the script:
   - `#!/usr/bin/env bash` and `set -euo pipefail`
   - a header block with goal, requirements, expected duration and how to roll back
   - idempotent: running twice must do no harm
   - checks its assumptions up front (right folder, compose project, free disk space) and otherwise stops
   - asks nothing on the terminal: the gate starts it without one. A secret it needs is made or read on the server
   - logs every step readably, without secrets or personal data: Claude reads the output
3. **No hostnames, IP addresses, usernames or secrets** in the script: the repo is public.
   Read them from the server environment (a file under `/etc/` or environment variables) and document which.
4. A new service in a shared Docker network never gets the name of an existing service
   (every service name is also a network alias there).
5. Add the task to the checklist in `ops/servertaken/README.md` with number, goal and the check afterwards.
6. Add a numbered task with `/servertaak-toevoegen`, which pins the script to a commit SHA. The owner never gets a loose
   command, in chat or in the PR.
