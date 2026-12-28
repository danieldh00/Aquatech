# WordPress shop in its own containers on the VPS

**Done**
- Servertaak 0024 and stack `ops/wpshop`: restore from a Duplicator backup as a closed test copy, or as the live shop with `--live`; nightly backup and restore. Line 011 in the fixed command of the VPS.

**Not done**
- No Cloudflare or DNS change, no switch-over. No copy of the shop's backups outside the VPS. Bewaking does not watch the shop.

**Choices**
- ADR 0181: own stack and tunnel, Duplicator's own installer on the command line, MariaDB.

**Work for the owner**
- Backup, upload, approve the test address, run the fixed command: `docs/vps-wordpress-shop.md`.
