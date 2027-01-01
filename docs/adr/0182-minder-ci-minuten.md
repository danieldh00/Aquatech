# ADR 0182: Fewer CI minutes without fewer checks

Status: accepted (2026-12-29), the savings requested by the owner; the choices below are the advised options of the builder (ADR 0018).

## Context
In a private repository GitHub bills every job per started minute. In a sample of two weeks 36% of the minutes went to pushes to `develop` and
`master`, mostly repeating what the pull request had just run, and 37% to jobs of less than 30 seconds. `release.yml` slept ten minutes per
push, and the smoke tests waited up to 50 minutes for the roll-out on a normal runner. This also helps while the repository is public: fewer jobs in the queue.

## Decision
1. **A push does not repeat a known result.** `.github/scripts/al-getest.sh` lets a push skip `backend`, `frontend`, `playwright` and, on a
   `master` push that publishes nothing, `bouwen`. Only when the pushed tree equals the head of the pull request, that head contained its base,
   and the job was green there or its files were not touched. A push with only the files that `release.yml` writes skips too; the same commit goes
   onto `master` with `[skip ci]`. Any doubt or API error runs everything. A published image is always built and smoke tested first.
   Each push has its own concurrency group in `app-ci.yml` and `e2e.yml`, so a newer push never cancels one that still had to be tested.
2. **Small jobs together.** `guards` and `semgrep` are one job each, with steps instead of jobs.
3. **Light jobs on `ubuntu-slim`** (one core, a third of the price, at most 15 minutes, no Docker): the scope and summary jobs,
   `version-must-increase` and the wait for the roll-out. `RUNS_ON` (ADR 0159) still goes first where it did.
4. **No waiting on a paid runner.** `release.yml` no longer sleeps: a release is one pull request (ADR 0169), so there is nothing to collect. Its safety net runs
   every three hours instead of every half hour. The smoke tests wait in four rounds on `ubuntu-slim`.

5. **The backend tests run in four parts** (added 2027-01-01, Melding: TAK-0658). One job took 22 to 30 minutes and was cancelled once at its limit. Now
   `backend-stijl` (Pint, PHPStan) and four jobs `backend-tests` run side by side, each part with its own PostgreSQL. `backend-test-parts.php` divides the
   files by size, so there is no list of times to keep. The job `backend` keeps its name for `al-getest.sh`: it needs every part, adds the coverage
   together (`backend-coverage.php`) and keeps the minimum of 80% on the total. Chosen over several processes in one job: a runner has
   four cores and one PostgreSQL to share, and that needs an extra package. The price is about four extra job starts of under a minute each.

The names of the required checks do not change, and a pull request runs what it ran before.

## Consequences
- Two separate merges to `master` within ten minutes (a hotfix next to a release) can now become two versions.
- A missed release push is picked up within three hours instead of half an hour; start `release.yml` by hand to go faster.
- Tests that depend on the clock or on something outside the repository show up in the next pull request, not in the push after the merge.
- The Claude reviews stay on `ubuntu-latest`. The action refuses to run in a pull request that changes `claude-review.yml`, so another runner can only
  be tried after the merge, and a failure there blocks every pull request.
