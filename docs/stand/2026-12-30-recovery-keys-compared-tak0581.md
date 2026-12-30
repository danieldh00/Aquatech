# Recovery keys compared on the screen (TAK-0581)

- Why: comparing two 12-character fingerprints by eye, and pasting a key without feedback, went wrong.
- Built: 0026 sends `master_key` and `app_key` (fingerprints) with `copy-result`; `RemoteCopy::keys()` compares; card
  "Sleutels voor herstel"; Bewaking `sleutels-thuis`; `app_key_problem` in 0022. No migration (setting `backupRemoteCopy`).
- An older script at home sends no fingerprints: the card then says "Nog niet gemeld door de Proxmox", without a warning.
- After the release: move the checkout on the VM of the restore test to the release once.
