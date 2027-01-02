# The gate for server tasks also on the VPS

- Built: the gate of ADR 0197 works on the VPS too, the MCP server knows two servers, and `installeren.sh` got `--vps`. Design and threat model: ADR 0199.
- Putting the gate on a server is now one script (`neerzetten.sh`), used for the Proxmox host and for the VPS.
- Tested in the sandbox with containers that stand for the Proxmox host, apps01 and the VPS: real ssh, sudo and Docker; install, run again, close and take away. With the key of the container another
  command, a terminal, forwarding, another user and another address are refused. The gate was also asked about real pull requests of this repository.
- Not tested: the real VPS (systemd-run, its sshd settings), and a real start there.
- Owner: one command, see *The VPS* in `deploy/apps01/poort/README.md`. Nothing runs or is reachable before that.
