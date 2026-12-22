# Automatic release develop -> master (Melding: TAK-0348, ADR 0169)

1. **Done:** `scripts/release/release-gate.js` + tests, runbook `docs/release-develop-master.md`, `docs/WERKWIJZE.md`.
2. **Separate workflow PR (owner merges):** `release.yml` merges `master` back into `develop` after the version commit.
3. **Before the first release:** TAK-0335, TAK-0338 and TAK-0346 were done before "te testen" existed; the gate blocks on
   them until a test-round melding is approved.
4. **Not proven yet:** a real release PR through the gate; only the dry run on the real `develop` was done.
