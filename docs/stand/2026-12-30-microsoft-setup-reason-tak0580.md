# Microsoft setup: reason on the screen, way out for Microsoft only (Melding: TAK-0580)

## What is there
- A failed automatic setup answers 422 instead of 502, so the screen shows the reason, for mail and for signing in.
- `EGRESS=microsoft` and servertaak 0027 (ADR 0185).

## Not in this PR
- Other links that answer 502 with a message (Drive, Visma) have the same loss of the reason; not checked per screen.
- Not tried on a real server; the script is tested with fakes.

## For the owner
Only when Microsoft must work on the VPS: `aquatech-servertaken taak 0027 --microsoft`, after the release.
