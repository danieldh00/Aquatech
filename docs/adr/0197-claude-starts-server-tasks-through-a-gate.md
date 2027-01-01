# ADR 0197: Claude starts server tasks through a gate on the Proxmox host

**Status:** accepted · **Date:** 2027-01-01 · Melding: TAK-0646

## Context
The owner runs every server task himself, with one fixed command on the Proxmox host. Without a laptop nothing moves. He asked for a way to let
Claude do it (2027-01-01), for all his projects on apps01 that have server tasks. The VPS is out of scope for now.

## Decision
No shell for Claude, but a few fixed actions, in two parts:

```
Claude -> Cloudflare Access (sign-in) -> own tunnel -> MCP server (container on apps01) -> ssh, forced command -> gate (Proxmox host)
gate -> aquatech-servertaken (fixed starter) -> ssh -> servertaken.sh of the project, on apps01
```

- **The gate decides** (`deploy/apps01/poort/servertaken-poort.py`), the MCP server only passes on. The gate accepts one JSON request with a fixed
  action: look at the host, look at a project, list its open tasks, start them, read a run.
- **Which code.** Only the merge commit of a pull request that is merged into the branch of the project, with a passed Claude code review and Claude security
  review from GitHub Actions on its last commit. The gate asks GitHub itself. Never older than the last commit it ran.
- **Which projects.** `/etc/servertaken-poort/projecten.json` on the host, writable for root only. No action changes it. A project fits when its
  `servertaken.sh` has the remote actions `status`, `openstaand-check` and `openstaand-run`, and its pull requests get both reviews.
- **What needs a yes.** A task is undoable only when the project says so, in `zonder-akkoord.txt` at the same commit. Any other open task makes the
  gate refuse, until the request names exactly those tasks with the words of the owner. That is a separate tool, marked destructive, so Claude can be
  set to always ask the owner before it.
- **Nothing of a repository runs on the host.** The starter sends the script to apps01, as it did before.
- **Runs** are systemd units on the host: they go on when the chat, the tunnel or the container stops. One at a time. Output and every request, refused ones too, are
  kept in `/var/log/servertaken-poort`.
- **Sign-in.** Cloudflare Access with Managed OAuth does the OAuth part that a Claude connector needs. The MCP server checks the signed assertion again: signature,
  application, expiry and e-mail address.

## Threat model

| Who or what | What they can do | What stops the rest |
|---|---|---|
| Somebody on the internet | see a sign-in page | Access, and the second check in the MCP server when Access is set up wrong |
| A website the owner visits | send requests along with the sign-in cookie of Access | the MCP server takes only JSON and no other origin than Claude; the cookie is SameSite Lax |
| Claude misled by text it reads | start open, reviewed, undoable tasks a bit early; read status | fixed actions; no commands or paths in a request; "always ask" on the other tool |
| Claude that claims a yes it did not get | start reviewed tasks that cannot be undone | the host cannot see the chat. "Always ask" puts the question to the owner himself; his words and the task list are in the log |
| The MCP container or its key | the same as Claude | key works only from apps01 and only for the gate: no shell, terminal or forwarding; its user may run one command with sudo |
| Root on apps01 | the same, and apps01 itself, as before | the gate and its list are on the host and no server task can change them |
| A malicious pull request | nothing until it is merged with both reviews | the same rule as for every release; changes of workflow files are merged by the owner |
| Somebody who takes over the GitHub account | run code on apps01, as before | not on the Proxmox host or its other machines |

## Alternatives
- An MCP server with a root shell: one mistake or a leaked key reaches every VM and the back-ups on the host.
- A tool in the existing MCP server of the app: the app would hold a key to the host, and it only knows one project.
- OAuth in the MCP server itself: much code that has to be right, while Access does it.
- Marking the tasks that cannot be undone: a forgotten mark would be dangerous. Now a forgotten mark only costs a question.

## Consequences
- The gate is installed and updated by hand, by the owner (`deploy/apps01/poort/installeren.sh`). That is on purpose.
- Without GitHub nothing starts, and looking does not work either: also for `status` the script comes from a reviewed commit.
- A project with loose numbered scripts and no list of open tasks has to get a `servertaken.sh` first.
- A run that passes three hours is stopped on the host; what was already started on apps01 may go on there.
