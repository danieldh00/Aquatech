# Dependencies

Security updates run by themselves (Melding: TAK-0547):

- `.github/workflows/pakketten.yml` looks every day for advisories in `backend/composer.lock`, `frontend/package-lock.json` and
  `tests/smoke/package-lock.json` (`.github/scripts/pakketten.sh`). It opens one PR to `develop` (branch `pakketten/beveiliging`) that
  updates only the packages concerned. The PR merges by itself (squash) once the required checks and both Claude reviews are green;
  set it to draft to hold it. An advisory without an update within the version limits turns the run red: raise the limit in
  `composer.json`/`package.json` in a normal PR.
- It opens the PR with `RELEASE_PUSH_TOKEN` (environment `release`), because a PR made with the standard token starts no checks. The
  token needs "Pull requests: write" besides "Contents: write".
- In a PR the audit only blocks when that PR changes the lock file, so a new advisory no longer stops unrelated work.
- Images: Trivy in `images.yml`. Secrets: gitleaks in `security.yml`; `.gitleaks.toml` exempts only the made-up keys of the tests, by value.
- Base images and GitHub Actions are pinned to a digest or SHA. Dependabot (`.github/dependabot.yml`, read from `master`) opens at most one PR a week to
  `develop` for each of: Dockerfiles, compose files, Actions. No new main versions of a database or runtime.
  GitHub gives a run that Dependabot starts no secrets, so the Claude reviews stay red at first. Update the branch from `develop` under an own account: then all
  checks run as usual. The PR of the Actions changes workflow files, so the owner merges it.

Ordinary updates (no advisory) are made by hand in their own PR. PostgreSQL stays on 17: see `docs/postgres-versiewissel.md`.
