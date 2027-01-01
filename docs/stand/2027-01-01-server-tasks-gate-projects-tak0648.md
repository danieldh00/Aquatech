# Two more projects for the server task gate (Melding: TAK-0648)

- `projecten.json` has entries for the dashboard and the running tool. Their repositories got an `ops/servertaken.sh` that looks at the server itself to see what is open, and an `ops/zonder-akkoord.txt`.
- `installeren.sh <commit> --projecten` with `PROJECTEN="<name> <name>"` adds projects to a gate that is already installed. It asks nothing, leaves existing entries alone and does not touch apps01.
- Tested in the sandbox: the starter with both scripts, and the tests of the gate. Not tested: the real server.
- Owner: that one command on the Proxmox host, see `deploy/apps01/poort/README.md`, "Another project".
