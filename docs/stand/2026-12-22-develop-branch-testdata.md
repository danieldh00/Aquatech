# Branch develop + test data on apps01 (decision Daniël 2026-12-22, ADR 0167)

1. **What is there:** `php artisan testdata:vullen [--opnieuw|--weg]` (domain `TestData`, feature test), config
   `app.testdata` from env `TESTDATA`, compose passes `TESTDATA`; servertaken: channel `develop` with a signature check
   per channel (`lib.sh cosign_identity`), 0002 tops up test data after a healthy update when `TESTDATA=aan`, new
   `0023-ontwikkelomgeving.sh` (refuses `DB_MODE=eigen`), fixed command `servertaken.sh ontwikkelomgeving ...` and host
   task 040 (only the new servertaken on the fixed commit). Tests: `0002`, `0023`, `servertaken-list`.
2. **What not (separate workflow PR, owner merges):** images.yml tag `develop` (release.yml stays master only), reviews and
   version check on PRs to `develop`, version check exception for `develop` -> `master`.
3. **Builder's choices:** test data added to the real organisation (the owner's own accounts see it), recognisable by
   `TEST-` numbers and `@example.test`; orders on account/own delivery (no Mollie, no DPD); removal follows blocking
   foreign keys.
4. **Manual work for the owner:** recreate `develop` from `master`, ruleset on `develop`, merge the workflow PR, run
   `servertaken.sh openstaand` (task 040); only when real work has moved to the VPS: `servertaken.sh ontwikkelomgeving aan`.
