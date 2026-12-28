# Work orders, planning, mobile app and recovery codes (Melding: TAK-0534, TAK-0551)

## What is there
- TAK-0534: audit findings D-018, 023, 024, 066, 067, 068, 069, 070, 092, 139, 150, 184 and 303. Details per feature in `docs/features/` (work-orders, planning, mobile-app, offline-work).
- D-018: the costing half was already solved (TAK-0528); this PR adds the kind of hours on the phone.
- TAK-0551: recovery codes need a code from the app once 2FA is on (ADR 0147, addendum).

## Choices
- After a conflict the typed parts win per part, not per field; the screen says to check them before saving.
- With the planning filtered on one installer only a job without anybody gets that installer; an assigned job keeps its own.
- An appointment page that was open during the update asks the customer to load it again (422), because it does not send the moment yet.
- New recovery codes do not accept a recovery code as proof.

## Not in this PR
- Refused bookings are shown per device: the queue stays in the browser (ADR 0082).

## For the owner
Nothing.
