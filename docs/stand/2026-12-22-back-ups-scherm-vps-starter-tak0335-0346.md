# Back-ups screen on the VPS and one fixed command (TAK-0335, TAK-0346)

1. **What is there:** the Back-ups screen fits a server with a WAL archive (own explanation, long names inside their
   card, no old Drive copy shown as current); servertaak 0010 never removes a dump that is only on this server unless
   three newer ones exist; `deploy/vps/servertaken.sh` as the one fixed command of the VPS with the task list in Beheer >
   Systeem > Updates; an hourly clean-up of expired rate-limit files; 0022 tests for `APP_IMAGE` as tag and digest.
2. **Not yet:** Google Drive on the develop stack stays postponed; making the repository private stays on hold (ADR 0159).
3. **Choices:** three uncopied dumps instead of all of them, so the disk stays bounded; one list file for app and script;
   the VPS is recognised by its ledger or `wal.json`. ADR 0164 amended.
4. **Work for the owner:** after develop is merged to master, run the fixed command from Beheer > Systeem > Updates once
   as root on the VPS.
