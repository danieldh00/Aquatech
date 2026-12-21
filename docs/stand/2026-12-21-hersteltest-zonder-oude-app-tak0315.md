# Restore test without the old app (Melding: TAK-0315)

1. **What is there:** servertaak 0007 (restore test) failed on every run since 2026-12-18: it still passed
   `ops/compose.smoke.yaml`, which was removed with the old app (TAK-0201), and `compose.hersteltest.yaml` still
   overrode the removed service `oude-app` (compose rejects such a project). Both are gone. `0007.test.sh` now fails
   when a compose file the task passes does not exist, and runs a real `docker compose config` on the restore-test
   project (dump and chain) where docker is installed (the fake docker in the test hid the missing file).
   New host task 038 `038-hersteltest-zonder-oude-app` puts the servertaken of hub-prod on the fixed commit and runs
   the restore test once.
2. **What not:** nothing else in the backup chain changed.
3. **Builder's choices:** a host task instead of waiting, because the update timer swaps images only and never the
   repo checkout the restore test reads its compose files from.
4. **Manual work for the owner:** run the fixed servertaken command once (task 038). Afterwards Beheer > Systeem >
   Back-ups and Bewaking show the new outcome.
