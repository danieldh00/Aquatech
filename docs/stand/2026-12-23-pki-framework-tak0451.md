# Security update of pki-framework (TAK-0451)

**Done**
- `spomky-labs/pki-framework` 1.6.4 to 1.6.5 in `backend/composer.lock`: the advisory GHSA-p4fv-3wh4-fgcj (medium, published 2026-12-23) made `composer audit` fail on every PR with backend checks.

**Choices**
- Only this package is updated. It comes in through `laravel/fortify` > `laravel/passkeys` > `web-auth/webauthn-lib`; the app itself does not use passkeys.
- Its own PR, apart from other work, because the release needs it.

**Work for the owner**
- None.
