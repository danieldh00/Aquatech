# Microsoft setup: reason on the screen, test stand for a copy of production (Melding: TAK-0580)

## What is there
- A failed automatic setup answers 422 instead of 502, so the screen shows the reason, for mail and for signing in.
- `EGRESS=test`, `App\Support\TestStand` and servertaak 0027 (ADR 0185): test services reachable, only mail sent with a button leaves.

## Not in this PR
- Other links that answer 502 with a message (Drive, Visma) have the same loss of the reason; not checked per screen.
- Not tried on a real server; the script is tested with fakes.

## For the owner
After the release, on the VPS: `aquatech-servertaken taak 0027 --test [address]`, then fill in test keys (Mollie, DPD, GO!, Visma sandbox).
