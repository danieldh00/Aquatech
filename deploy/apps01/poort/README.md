# Gate for server tasks (ADR 0197)

Claude starts server tasks on apps01 through this gate. Installed by the owner, once; after that only to update the gate itself.

## Install
1. **Cloudflare, tunnel**: make a tunnel `servertaken` with one public hostname, `<host>` -> `http://mcp:8080`. Keep its token at hand.
2. **Cloudflare, Access**: a self-hosted application for `<host>`, with one policy: Allow, only the e-mail address of the owner. Under Advanced settings:
   Managed OAuth on, allowed redirect URI `https://claude.ai/api/mcp/auth_callback`, localhost and loopback clients off, grant session duration 1 month.
   Under Cookie settings: SameSite **Lax** and HttpOnly on, so that another website cannot use the sign-in of the browser.
   Note the AUD tag and the team domain.
3. **Proxmox host, as root**, at the merge commit of a pull request (`--proef` at the end only shows the plan):
   ```
   REF=<full commit>; curl -fsSL "https://raw.githubusercontent.com/danieldh00/Aquatech/$REF/deploy/apps01/poort/installeren.sh" -o /root/poort.sh && bash /root/poort.sh "$REF"
   ```
   It asks for the host name, team, AUD tag, e-mail address and token. Before anything is reachable it checks that the container gets an answer from the gate.
4. **Claude**: Connectors > Add > Add custom connector, `https://<host>/mcp`, then Connect. Tool permissions: `start_tasks_after_owner_approval` on **Always ask**, the
   others on Always allow.

## Use
- Close everything at once, on the host: `servertaken-poort uit` (open again: `aan`). What happened: `servertaken-poort logboek`.
- Update the gate, or a wrong answer given: run the installation again; it shows every earlier answer, Enter keeps it. A new token: first remove `/opt/apps/servertaken-mcp/secrets/tunnel_token` on apps01.
- Take it away: the same command with `--verwijderen`.

## Another project
1. In its repository: a `servertaken.sh` with the remote actions `status`, `openstaand-check` (exit code 10 and lines `  - NNN-name` when something is open) and
   `openstaand-run`, and both Claude reviews on every pull request. Both checks must turn red on a blocking finding and when the review gives no
   result, and a push that changes `ops/` or `.github/` after a passed review must be reviewed again: the gate only sees green or red. Optional: `zonder-akkoord.txt`; without it every task needs a yes.
2. Here: an entry in `projecten.json`. `checks` are the names of its two review checks as GitHub shows them.
3. On the host, by the owner, as root. This asks nothing, adds only the named projects and leaves the rest as it is:
   ```
   REF=<full commit>; curl -fsSL "https://raw.githubusercontent.com/danieldh00/Aquatech/$REF/deploy/apps01/poort/installeren.sh" -o /root/poort.sh && PROJECTEN="<name> <name>" bash /root/poort.sh "$REF" --projecten
   ```
