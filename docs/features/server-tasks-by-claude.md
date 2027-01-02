# Servertaken door Claude
Claude can list the open server tasks of a project on apps01, start them and read how they ended, also when the owner has no laptop. Tasks that cannot be undone wait for his yes.
On the VPS too (ADR 0199): the open tasks of hub-test and hub-prod and a few fixed jobs (server files, website, WordPress shop). There everything waits for his yes.
Where: deploy/apps01/poort/ (gate on the Proxmox host, MCP server in mcp/, installeren.sh, neerzetten.sh, projecten.json, projecten-vps.json), deploy/apps01/pve/aquatech-servertaken.sh (fixed starter), deploy/apps01/pve/zonder-akkoord.txt (tasks that may start without asking). Runbook: deploy/apps01/poort/README.md
Tests: deploy/apps01/tests/servertaken-poort.test.js, servertaken-poort-vps.test.js, servertaken-mcp.test.js
ADR: 0197, 0199
