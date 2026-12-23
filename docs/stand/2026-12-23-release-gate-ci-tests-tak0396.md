# Release gate, CI and tests: findings of the code review (TAK-0396)

1. **What is there:** a test round no longer releases a melding that is rejected, in build, asked about, sent back or
   unknown. The gate solves a conflict on a released `changes/` fragment itself. The check `version-must-increase` refuses a
   migration number another branch has, and an edit of a fragment that is already on the base branch. A force-push no longer
   skips tests. The hook allows normal work on `develop` and refuses only a push to it. Tests: every address the leak test
   for purchase prices cannot read is on a list with a reason, and it reads Excel and PDF files too; the tenant check looks
   at each raw query; the count import test sees the last price; tests no longer share the file cache on disk, and a second
   run on the same database works.
2. **What not:** no workflow file changed. The smoke tests already run against the VPS through the repository variable
   `SMOKE_BASE_URL` (seen in the run of 2026-12-23), so that finding only needed documentation.
3. **Builder's choices:** two branches with one migration number are both refused, because the check cannot know which came
   first; one of them renames, the other starts the check again. Migration 0006 stays as it is (it is on `master`); the
   tests drop leftover functions instead. The existing raw queries without a tenant are in the baseline: they take ids that
   were read for the tenant, and row level security covers them.
4. **Work for the owner:** none.

## Main frontend bundle

The main bundle was 48 bytes under its limit of 46 KB. Vue, runtime-dom and vue-router now travel as one chunk
(`frontend/vite.config.ts`): 46.9 kB became 45.5 kB gzip, so about 1.6 kB is free. No source file moved and the limit is
unchanged. The mobile app loads 1.4 kB less, the planner page 3.6 kB more (the same file is already cached for who comes
from the app).
