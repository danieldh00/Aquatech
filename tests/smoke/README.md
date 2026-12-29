# Smoke tests after a rollout

Playwright tests against the live environment, read-only. `release.yml` starts the workflow
`.github/workflows/rooktests.yml` after every release (not after a run without a new version, Melding: TAK-0336). It waits until the server runs the new version (`wait-for-version.js`, up to 52 min in rounds of 13 on the cheap runner `ubuntu-slim`, a newer
live version counts too; the server rolls out within ~15 min) and then runs `rooktests.spec.js`. On a failure the run
fails and a GitHub issue is opened (label `rooktest`), or a comment is added to the open issue.

Secrets live in the GitHub environment `rooktest` (Settings > Environments > rooktest > Environment secrets;
*Deployment branches* = only `master`, so another branch cannot read them), all optional; without username and password
the signed-in tests are skipped:

| Secret | Contents |
|---|---|
| `SMOKE_USERNAME` | Test account with its own role without rights or with only `nieuws` (never `beheer`; the test only loads the dashboard), with two-step verification (the app asks it of every account, see `SMOKE_TOTP_SECRET`) and without a mandatory password change |
| `SMOKE_PASSWORD` | Password of that account |
| `SMOKE_TOTP_SECRET` | Setup key (text, base32) of that account's authenticator; the test computes the 6-digit code with it (RFC 6238) |
| `HEALTH_API_TOKEN` | Token of the health API (Beheer > Systeem > Bewaking > Health-API, Melding: TAK-0314). `wait-for-version.js` reads the version from `/health` with it, and the public test checks the contract. Without it the wait for the version and that test are skipped: the public `/api/health` no longer exists. |

Repository variable `SMOKE_BASE_URL`: the environment that follows `master`, so the VPS (ADR 0167). Without it the tests run
against `https://aquatech.den-hollander.com`, which follows `develop`.
Start by hand: Actions > Rooktests > Run workflow (optionally without waiting for a version).
Locally: `cd tests/smoke && npm ci && npx playwright install chromium && SMOKE_BASE_URL=… npx playwright test`.
