# CI, rollout and technical leftovers (TAK-0336, TAK-0337)

1. **What is there:** scheduled Mollie and GO! rounds as unique jobs on `database_long` (`ScheduleOrderTest`); one
   statement per connection for `app.tenant_id` (`RowLevelSecurityTest`); servertaak 0002 refuses an app and a web image
   of different commits (3 attempts, then a visible failure, nothing changed); smoke tests on the frontend's Playwright
   version; leftovers of `hub-proef` removed or explained in `ops/README.md`.
2. **What not:** the workflow part is its own PR, merged by the owner: smoke tests started by `release.yml` only after a
   real release, no publish for a master push that a version bump still follows, commit label on both images, forks never
   on the self-hosted runner, `npm audit` for `tests/smoke`. Until that PR is on the branch that builds an image, its web
   image has no commit label and 0002 accepts the pair as before.
3. **Builder's choices:** Bewaking stays in the scheduler process: it must also report a queue that stands still, it runs
   first, and `schedule:work` starts every minute in its own process, so it never delays the next heartbeat. Rounds that
   only queue mail stay closures. Migrations look up the table `tenants` first only inside a transaction, not by role.
4. **Manual work for the owner:** run the fixed command on the Proxmox host (host task 041) and on the VPS (task 007).
