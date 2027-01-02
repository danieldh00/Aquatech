# Runbook: release develop to master

Decision: ADR 0169. The hourly run does this; by hand only when it failed.

## Builder, after the merge into develop
1. Wait until the development environment runs the merge (images about 10 minutes, update timer 15 minutes). A sandbox
   with a commit of `develop` that has the merge needs no waiting.
2. `set-request-status` with `status: testing`, `test_instructions` (a few plain steps, Dutch) and `test_url` (the
   screen on the development environment). Never `done` at this point.
3. A fix because the test failed keeps the TAK code of the melding: after its merge set `testing` again. The old approval
   no longer counts. There is no fixed waiting time (owner, 2026-12-30, Melding: TAK-0599); the gate checks that the test
   saw the last change instead:
   - Claude (`approve-request`): `tested_commit` is a commit of `develop` that has the last change of the melding. The
     commit of an own branch does not count, because the merge is squashed.
   - A person (button in the dashboard): the melding was set to `testing` after the last change. So never set it before
     the development environment runs the merge (step 1).
   Any other later work on merged code (a review finding, a leftover, an extra wish) gets a new TAK code, also in the commit
   messages and the squash message. A code that comes back ties releases together: the gate refuses an older commit when one
   of its meldingen changed later on `develop`, so everything in between has to be approved first. Seen on 2026-12-23: PR 1217
   named TAK-0361 and TAK-0362 again and held back the approved PRs 1200 and 1203.
4. Always put `Melding: TAK-xxxx` in the PR: without it the gate treats the change as technical and does not wait for a test.

## Release run
1. Save the raw JSON answer of `list-open-requests` to a file, unchanged, one for AquaTech and one for aquatechservice.nl (PRJ-0010,
   built in the Hub too). Never write an approval yourself.
2. `node scripts/release/release-gate.js --approvals open.json --approvals open-site.json`. Says a line "status unknown"? Save the `get-request`
   answer of that melding too and add it with another `--approvals`. That is normal for every approved melding: only
   that answer says what was tested.
3. `READY`: run again with `--open`. With `PARTIAL` above it, the release holds the approved oldest part of `develop`;
   the newer changes wait there. `WAITS` lines next to `READY` are normal then.
4. `--open` pushes one branch `release/<date>-<sha>` with `git push` (the GitHub proxy refuses the REST call for it). The
   owner allows the hourly run to do that from now on (2026-12-22), only for an approved commit. It never pushes to
   `master` or `develop`. The PR gets auto-merge, also with workflow files in it. The branch always holds one commit more than
   `develop`: a merge of `master`. GitHub counts checks per commit, so without it the green checks of the push run on `develop`
   would let the PR merge before its own runs are done (Melding: TAK-0452).
5. Run it in a cloud session of this project: turning on auto-merge goes through the GitHub proxy of those sessions
   (`pulls/<n>/ccr/auto_merge`). With a plain `gh` that step fails; the next run in a cloud session repairs it.

To hold a release: set the release PR to draft. The gate leaves a draft alone. Set it back to ready and the next run
turns auto-merge on, or merges it at once when all checks are already green.

| Output | Action |
|---|---|
| `SET DONE TAK-x version y` | `set-request-status` done with that version |
| `WAITS` | nothing; the tester or a builder is on it |
| `REVERT TAK-x` | a builder reverts it, see below |
| `MUST CLOSE` | run with `--open`; it closes the release PR |
| `RELEASE PR INCOMPLETE` | run with `--open`; it adds the label or auto-merge that is missing |
| `RELEASE PR MERGED` | nothing; every check was already green, the next run gives the version |
| `RELEASE PR OPEN` with a red check | a builder looks at it; fixes go through `develop`, then close this PR |
| `SMOKE TEST FAILED` | report it to the owner right away |
| `BLOCKED: TAK-x: ...` | nothing by itself: the oldest melding on `develop` is not approved yet; test that one first |
| `BLOCKED: ... claude-review.yml differs from master` | the owner merges that file to `master` in its own PR |
| `BLOCKED: ... conflicts with master` | see "Master and develop conflict" |

## Old WordPress shop: live without a Hub release
Decision of the owner, 2026-12-30 (Melding: TAK-0599). A change that touches only the old WordPress shop (`ops/wpshop/`,
its server task, tests and docs) reaches the shop by a job on the VPS, not by the Hub images. It does not wait for a release:
1. Its PR stays open until the change is tested completely, and merges last. A change that is merged but not approved
   holds up the release of the Hub. So with auto-merge still off: update the branch from `develop`, wait until CI and both
   Claude reviews are green on that head commit, then test that commit in the sandbox. A trial on the VPS on a closed copy
   (`--proef`) may run from that commit too, with the check of step 3, and only when `taak 0028 --status` with the same SHA
   ends without an error and does not say `een ronde is afgebroken`: any other action, `--proef` too, first repairs such a round on the live shop, so
   do that from a commit of `develop`. Nothing else may run from an open PR.
   Then turn on auto-merge. After the merge, set `testing` and approve at once with the merge commit as `tested_commit`,
   but only when `git diff <tested commit> <merge commit> -- <files of the change>` is empty. Otherwise test again.
2. Take the full SHA of that merge commit on `develop`. Never a branch name.
3. The job also moves the checkout of the Hub on the VPS to that commit, so look for server files of the Hub that are
   not released yet: `git diff --name-only origin/master <sha> -- deploy ops`. Files of the old shop, docs, tests
   (also `ops/smoke-test.sh`, which only CI runs) and `deploy/vps/servertaken.sh` with only a change for a shop task are fine. Anything else, such as a compose file, `lib.sh`
   or another server task: do not start the job; wait for the release, or take an earlier commit without that file.
4. Ask the owner for his yes and start the job through the gate: connector `servertaken`, `server: vps`, project `wpshop`, job
   `shop-bijwerken` (or `plugins-…`) with that SHA (`AGENTS.md`, *Server tasks*; `deploy/apps01/poort/README.md`, *The VPS*).
   Only when the gate is down, or for an action without a job (`--proef` from an open PR, `--terugzetten`), give him the command:
   `sudo TASKS_REF=<sha> /usr/local/sbin/aquatech-servertaken taak 0024 --installeren` (another task: only the end differs).
   Without `TASKS_REF` it takes `master`, which does not have the change yet. Never `bijwerken` or the command without
   `taak`: those also restart or change the Hub.
5. Until that change is in a release, every later job or command for the shop (`taak 0024` or `taak 0028`, also `--terugzetten` or
   `--terug`) needs the same SHA, or a newer one that passes step 3. Without it the checkout goes back to `master` and the
   shop can lose the change without a message.

The melding still follows the normal route: `testing`, approval, and `done` with the version of the next release.

## Master and develop conflict
- **The release PR was squashed** (`git show -s --format=%P <merge>` gives one parent): `master` has the content but not
  the history, so nearly every later change conflicts. Make one commit with the files of `master` and two parents,
  `git commit-tree origin/master^{tree} -p origin/master -p <released develop commit>`, and bring it to `master` in a PR
  without file changes, merged with a merge commit. The next run of `release.yml` merges `master` back into `develop`.
- **Only a file in `changes/`**: a released fragment was edited on `develop` afterwards. Delete that fragment
  on `develop` and put the addition in an own fragment (the check `version-must-increase` refuses every edit of it, also one
  that restores the text). An older commit of `develop` from before that repair is no problem:
  the gate leaves the fragment out as `develop` did, puts a merge of `master` on the release branch and lists the file in the PR.
- Anything else: a builder resolves it.

## Revert
1. Branch from `origin/develop`, `git revert <commit on develop>`. Keep the line `This reverts commit <sha>.` in the message.
2. Restore the migration files (`git checkout origin/develop -- backend/database/migrations`): they already ran.
3. PR to `develop` with the `Melding:` line. The melding stays open.
4. Later work on the same lines makes the revert inexact; the gate then keeps waiting for an approval of that melding.

## Test round
Changes that are `done` without an approval cannot go back to "te testen". File one melding with a title that ends in
`(covers TAK-0001, TAK-0002)`, set it to building and then testing, and let it be approved.
The round counts only for meldingen that are "te testen" or done themselves. For a covered melding that is not in the
list of open requests the gate asks its `get-request` answer (`status unknown`): it may be rejected.
