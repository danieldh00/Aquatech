# ADR 0199: The gate for server tasks also on the VPS

**Status:** accepted · **Date:** 2027-01-02 · Builds on ADR 0197

## Context
Claude starts server tasks on apps01 through a gate (ADR 0197). The owner asked for the same on the VPS (2027-01-02). That server is production: the
production Hub, the WordPress shop and the website aquatechservice.nl, next to the test stand. It holds no other projects. It already has a fixed command,
`aquatech-servertaken` (`deploy/vps/servertaken.sh`), which needs a stack (`STACK`) and a commit (`TASKS_REF`).

## Decision
The same gate program on the VPS itself, reached by the MCP server that is already there:

```
Claude -> Access -> tunnel -> MCP server (apps01) -> ssh, forced command -> gate (VPS) -> aquatech-servertaken (VPS)
```

- **The VPS decides.** It asks GitHub itself whether a commit is merged with both reviews passed. apps01 and the Proxmox host cannot overrule it.
- **Three projects** (`projecten-vps.json`): `hub-test` and `hub-prod` take only merge commits of `master`, so only releases. `wpshop` takes only merge commits of
  `develop`, never older than the last one that ran through the gate. It never runs the open tasks of the stack whose checkout it borrows.
- **Everything needs the owner's yes**, for exactly the tasks named. There is no list of exceptions on the VPS, so no pull request can add one.
- **Jobs.** Some work is not in the list of open tasks. A few jobs with fixed arguments are allowed, each one alone and with a yes. A job that deletes for good or
  asks for a secret is not among them: the owner keeps doing those himself (restoring a shop or a back-up, filling production, removing the old website).
- **One connector.** Every tool got an optional `server` (`apps01` by default, or `vps`). Nothing changes in Cloudflare and no port is opened.

## Threat model (what differs from ADR 0197)

| Who or what | What they can do | What stops the rest |
|---|---|---|
| The MCP container, its key, or root on apps01 | claim a yes and start reviewed, released tasks or a fixed job on production | no shell, no own code, no other arguments; nothing in the job list deletes for good; the log on the VPS; `servertaken-poort uit` |
| Somebody who steals the key | nothing | it works only from the address of the home network, and only for the gate |
| Claude that claims a yes it did not get | the same as the container | "always ask" on `start_tasks_after_owner_approval` puts the question to the owner himself |
| A commit of `develop` for a Hub on the VPS | nothing | the gate wants a pull request into `master` |
| A reviewed server task | everything on the VPS, the gate included | tasks run as root there, as they did when the owner started them. The Proxmox host stays out of reach |

## Alternatives
- A second MCP server with its own tunnel and Access application on the VPS. Then apps01 has no part in it, but it costs the owner a second connector and
  memory on a full server, and the gate would have to trust its caller just as little.
- Through the gate on the Proxmox host: one more step that can fail, and a key to production on the host of all virtual machines.
- Tasks on `hub-test` without a yes: it shares its server with production. Possible later, when this has run well for a while.

## Consequences
- When the address of the home network changes, the key stops working until the owner runs the installation again.
- When apps01 or the home connection is down, Claude cannot start anything on the VPS; the owner still can, with the same command as before.
- A commit the owner ran by hand is not known to the gate. For the shop: leave the commit out, then the gate takes the newest.
