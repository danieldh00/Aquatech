# ADR 0147: Tweestapsverificatie zelf uitzetten in Mijn profiel

**Status:** geldig · **Besluit van:** Daniël, 2026-12-14 (Mijn profiel 1-op-1 met de oude app)

## Besluit
- Mijn profiel heeft weer "Uitzetten", zoals in de oude app: wachtwoord plus een code uit de app of een herstelcode (`POST /api/account/two-factor/disable`, 5 per 15 minuten).
- Dit keert het eerdere uitgangspunt om dat uitzetten bewust niet werd aangeboden (ADR 0013 noemt het niet; de code deed dat wel).
- Is 2FA voor de rol verplicht, dan vraagt de app direct daarna opnieuw om instellen. Het fundament blijft 2FA afdwingen.
- Herstelcodes worden met `hash_equals` vergeleken. Een gebruikte TOTP-code wordt door de Fortify-provider geweigerd bij herhaling.

## Addendum 2026-12-28 (Melding: TAK-0531)
- The own Fortify routes for two-step verification stay registered but are guarded (`GuardTwoFactorRoutes`): DELETE answers 404, and set-up, confirm, QR code and secret answer 409 `two_factor_already_on` once it is confirmed. So turning it off asks for a code.
- Recovery codes (Melding: TAK-0551): the two Fortify routes also answer 409 once 2FA is confirmed, so a password alone neither shows nor renews them. New codes go through `POST /api/account/two-factor/recovery-codes`: the password and a code the app shows now. A recovery code is not accepted there, because one leaked code would then give ten new ones. The set-up screen reads the codes before the confirmation and shows them after it.

## Gevolg
Mail en auditlog lopen via het Fortify-event `TwoFactorAuthenticationDisabled`, net als eerder.
