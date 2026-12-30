# ADR 0169: Release develop to master automatically after the tester's approval

Status: accepted (2026-12-22). Decision of the owner, 2026-12-22 (Melding: TAK-0348). Extends ADR 0167.

## Context
Builder PRs merge into `develop`; the owner had to open and merge every `develop` -> `master` PR by hand. The dashboard now
has the status "te testen" with an approval that only a signed-in reporter or the owner can give. That approval is
enough to release, without the owner.

## Decision
1. **Gate as a script** (`scripts/release/release-gate.js`, with tests), run by the hourly run. GitHub cannot read the
   dashboard, so the session passes the raw answer of the dashboard tools; the script decides, not the session.
2. **Only an approval after the last change counts**, of a test that saw that change, and only while the melding is "te testen" or done. Meldingen come from the PR title and the `Melding:` line. One
   melding without it stops itself and everything newer (point 9). See point 12 for how the gate knows what was tested. Work without a melding is listed in the release PR and does not block.
3. **Frozen branch.** The release PR comes from `release/<date>-<sha>` on the checked commit, not from `develop`, so a
   later merge into `develop` never travels along. Auto-merge with a merge commit; never squash.
   The branch holds a commit of its own on top, a merge of `master`, so only the runs of the PR itself count (Melding: TAK-0452).
4. **No bypass.** All required checks and both Claude reviews run on the release PR. A release
   PR with workflow files merges by itself too (decision of the owner, 2026-12-22, Melding: TAK-0375); only the PR that
   brings workflow files to `develop` is merged by the owner. A changed `claude-review.yml` blocks: the review action refuses to run on it, so that file goes to
   `master` first in its own PR.
5. **Approval lost, or a later fix or revert on `develop`** of something in the open release PR: the next run closes it. Between two runs the merge can win.
6. **Reverts.** An exact `git revert` cancels its change, unless it adds or edits a migration. Executed migrations stay (they only add) and are listed.
   Rejected, or not good for more than 1 working day: revert. A change that only waits for the tester is not reverted.
7. **Changes that were done before "te testen" existed** need a test-round melding: title ending in
   `(covers TAK-0001, TAK-0002)`, approved like any other. It never overrules the status of a covered melding: rejected,
   in build, an open question, sent back or unknown still blocks (Melding: TAK-0396).
8. **Version back into develop**: `release.yml` merges `master` into `develop` after the version commit (separate
   workflow PR).
9. **Approved oldest part first** (decision of the owner, 2026-12-22, Melding: TAK-0375). When newer meldingen wait, the
   gate releases the newest commit of `develop` up to which everything is approved. Never a change from the middle: later
   work may build on what comes before it. A melding that changed again or was reverted later on `develop` holds back its
   older version too. Technical work alone starts no partial release.
10. **One conflict the gate solves itself** (Melding: TAK-0396): a `changes/` fragment that `master` released and removed
    and that `develop` dropped as well. The release branch then is the approved commit plus a merge of `master` without that
    file. Every other conflict still needs a person.
11. **Claude may approve too** (decision of the owner, 2026-12-23): only in the dashboard, in the owner's session, and only
    when it tested every part of the melding in the browser on the test environment and saw it working. The comment on the
    melding says so. Anything it could not test completely, or that does not work, waits for the tester, and a rejection by
    the tester stands. The gate looks at how it was approved only to know what was tested (point 12).
12. **No fixed waiting time** (decision of the owner, 2026-12-30, Melding: TAK-0599). Until then an approval counted only 25
    minutes after the last change, because the development environment still ran the old build before that. The gate now
    checks it directly, from the conversation in the `get-request` answer: Claude's test report names a commit of `develop`
    that has the last change, and for a person the melding was set to `testing` after it, which the builder does once the
    environment runs the merge. Without that answer the gate says "status unknown": the melding waits, and no open release PR is closed over it.
13. **The old WordPress shop does not wait for a release** (same decision). A change that touches only that shop goes live by a
    VPS command pinned to its merge commit on `develop`; conditions in the runbook.

## Consequences
- With a partial release the tester tried the change on a newer `develop` than what goes to `master`. Accepted: `master` is
  still staging, and all checks and reviews run on exactly the released commit.
- The oldest unapproved melding decides what can go out, so test in the order of merging.
- A melding is done after the release to `master`, with its version, no longer at the merge into `develop`.
- A melding is approved by its own reporter, a tester of the project (dashboard setting), the owner, or Claude under point 11.
- Work approved under point 11 reaches `master` without a human test. Accepted: `master` is still staging. Look at this again before go-live.
