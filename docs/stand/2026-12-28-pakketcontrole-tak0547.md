# Daily check of the packages (TAK-0547, V-020)

- New workflow `pakketten.yml`: every day an audit of the backend, the frontend and the smoke tests; with an advisory one PR to
  `develop` that updates only the packages concerned (lock files only, no package code runs, the job with the token is separate).
- `app-ci.yml`: `composer audit` blocks only when the PR changes `composer.lock`; `npm audit` for the frontend is new, under the same rule.
- `security.yml`: the weekly npm audit of the smoke tests is gone; the daily check covers it.
- `renovate.json` removed: the Renovate app was never installed. Docs corrected (`docs/afhankelijkheden.md`).
- Owner: `RELEASE_PUSH_TOKEN` also needs "Pull requests: write"; without it the run turns red when it wants to open its first PR.
- Tested with a fake composer and npm (`ops/servertaken/tests/pakketten.test.sh`) and once for real on an old lock file. The workflow
  itself has not run yet: a schedule only starts from `master`, so after the next release.
