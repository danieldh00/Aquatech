# Keep the backups at home (Melding: TAK-0577)

## What is there
- Servertaak 0026 on the VM of the restore test, `pull-lib.sh` shared with 0022, `POST /api/backups/copy-result`, a card on
  Back-ups > Overzicht and the Bewaking check `kopie-thuis`.

## Choices
- See ADR 0184: on the VM and not on the Proxmox host, every hour, checked with the HMAC, no overwriting.
- A failed round is a warning only after a day: an update or a restart of the VPS fails a round now and then.
- After a rebuild of the VPS the old row of WAL files moves to a folder of its own, because the file names start again.

## Not in this PR
- Not run on the real VM. The size of its disk is unknown; the card shows the free space after the first round.
- Backups of the WordPress shop.

## For the owner
Once on the VM of the restore test, after the release: move the checkout to the release commit and run 0026 `--installeren`. It also
asks for the app key, which was an open step.
