# WordPress shop: backups also at home (TAK-0608)

- Built: `0024 --kopie` after the nightly backup, servertaak 0029 for the VM of the restore test, `/health/kopie` and the check `back-up-thuis`. Decision: ADR 0189. Runbook: `docs/vps-wordpress-shop.md`, *Copy at home*.
- Tested in a sandbox with real WordPress, MariaDB and nginx: a full copy, a second night with only the changes (36 KB against 98 MB), a download that broke off, both nights unpacked and compared with the shop, and a
  restore on an emptied server with other passwords. Wrong tokens, other spellings of the address and damaged files are refused.
- Fixed on the way: a backup from another server kept the database password of that server in `wp-config.php`, so a restore elsewhere failed.
- Not tested: the VM itself, a large download through the tunnel, and whether the shop fits on the VM.
- Open: one command on the VPS and one on the Proxmox, then a look at the size and the first night.
