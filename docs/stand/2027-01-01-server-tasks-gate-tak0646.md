# Claude starts server tasks through a gate (Melding: TAK-0646)

- Built: gate for the Proxmox host, MCP server with its own tunnel for apps01, one installation command. Design and threat model: ADR 0197.
- The fixed starter `aquatech-servertaken` got the read-only action `lijst` and settings for another repository.
- Projects ready for it: AquaTech and Avanta. The dashboard and the running tool have loose numbered scripts without a list of open tasks; they need a `servertaken.sh` first.
- Tested in the sandbox with containers that stand for the Proxmox host and apps01: real ssh, sudo and Docker, real pull requests of this repository. Also other commands, a terminal, forwarding, sftp and
  another address with the key of the container: all refused.
- Not tested: a real Proxmox host (systemd-run), a real tunnel with Access, the sign-in by Claude, and Avanta against GitHub.
- Owner: the steps in `deploy/apps01/poort/README.md`. Nothing runs or is reachable before that.
