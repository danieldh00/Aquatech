# ADR 0183: An administrator may leave the second step to Microsoft

Status: accepted (2026-12-29), wish of the owner. Extends point 4 of ADR 0186.

## Context
Signing in once must be enough, also when Microsoft reuses a session that is still open. Microsoft documents `amr` as an optional claim of
the v2.0 ID token and puts `mfa` in it only when the user completed MFA. It promises nothing about reused sessions, and another site saw no
confirmation with a real account. An authentication context (`acrs`) would be proof, but needs Conditional Access (Entra ID P1) and a policy
in every tenant.

## Decision
1. A setting per organisation, `microsoftLoginTrustMfa`: after a sign-in with Microsoft the own code is not asked, whatever Microsoft reports.
2. Off by default, only for the role Beheerder. The screen says that it is only safe when Microsoft requires MFA of every account.
3. It belongs to one tenant: another tenant id turns it off, unless the administrator ticks it in the same save (a first setup by hand).
4. All other checks stay (tenant, linked account, no guests), and a password always needs the code.

## Consequences
- Turning it on or off is in the audit log (`left_to_microsoft` in `settings.updated`).
- The app cannot check the MFA rules of the tenant. When they are loose, a Microsoft password alone opens the app.
- Security defaults (free) ask MFA of ordinary users only when Microsoft finds it necessary; Conditional Access (P1) can require it always.
- The audit log holds the methods Microsoft reported, so it shows whether the setting is needed at all.
