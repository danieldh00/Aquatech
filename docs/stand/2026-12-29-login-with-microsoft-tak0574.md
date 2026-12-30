# Login with Microsoft (Melding: TAK-0574)

## What is there
- Sign-in button, link in Mijn profiel, page Beheer > Koppelingen > Microsoft (inloggen) with automatic setup, check in Bewaking. Migration 0681.
- Tested in a browser against a simulated Microsoft: link, sign in with and without a second step there, guest, not linked, cancelled, forged state, unlink.

## Choices
- See ADR 0186. Resetting someone's two-step verification also removes the link.
- The mobile app (/pwa) uses the same sign-in page, so it has the button too.

## Not in this PR
- Not tested against the real Microsoft: that needs the app registration.
- No switch that forbids the password; it stays as the emergency way in.

## For the owner
Set up the link once in Beheer > Koppelingen > Microsoft (inloggen) as Globale beheerder, then link the own account in Mijn profiel.
