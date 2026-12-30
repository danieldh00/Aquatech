# ADR 0186: Signing in with Microsoft next to the password

Status: accepted (2026-12-29), requested by the owner; the choices below are the advised options of the builder (ADR 0018).

Number: was 0182 until 2026-12-30, the same number as "Fewer CI minutes"; the changelog of the release that brought it still says 0182.

## Context
Staff already do a second step at Microsoft and do not want to do another one here. Two-step verification stays mandatory in the app (ADR 0013).
Accounts exist already and must stay the same. The session cookie is SameSite=Strict.

## Decision
1. **OpenID Connect, authorization code with PKCE and a client secret**, on the endpoints of one tenant. No new dependency: two requests through
   the HTTP client of Laravel. The signature of the ID token is not checked, because it comes straight from the token endpoint over TLS (OpenID
   Connect Core 3.1.3.7, item 6); tenant, issuer, audience, nonce and times are.
2. **An own app registration**, apart from the one for mail, which may only sign people in. The tenant is a setting per organisation.
3. **Linking is done by the user, never by e-mail address.** Microsoft warns that addresses can change hands; the key is tenant id plus object id.
   Linking asks for the password and a code, because it adds a way in.
4. **Microsoft replaces our second step only when it reports one** (`mfa` in the claim `amr`). Without it our own code follows, so a tenant
   without MFA does not weaken the app.
5. **Microsoft returns to a page of the SPA**, which posts the code to the API. That keeps the session cookie SameSite=Strict.
6. **The password with the code stays**, for when Microsoft or the registration does not work.

## Consequences
- Blocking someone at Microsoft stops new sign-ins that way, but not the password here or a session that is open: disabling the user in the app stays needed.
- The client secret ends; Bewaking warns a month before. After that only the password works.
- A registration made by hand without the optional claim `amr` works, but keeps asking for the code.
