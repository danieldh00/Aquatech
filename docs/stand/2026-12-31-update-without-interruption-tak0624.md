# Update without interruption (Melding: TAK-0624)

- **What is there:** servertaak 0002 starts the new version next to the running one and switches the visitors in one step (ADR 0190).
  Tested with real containers and constant visitors in `ops/switch-test.sh`, which runs in the smoke test.
- **Not yet:** replacing PostgreSQL itself still gives a short interruption; a restore too.
- **Choices:** two sets with a file as the switch instead of one shared name; an update waits when there is less than 700 MB free memory.
- **By hand for the owner:** the fixed command once on the Proxmox host (task 046) and once on the VPS (task 013), after the release.
