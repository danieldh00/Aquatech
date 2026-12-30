# Release gate without the fixed wait (TAK-0599)

- Why: every round waited 25 minutes after the last merge, also when the test ran on the right commit.
- Built: `testProblem()` in `scripts/release/release-gate.js` checks the tested commit (Claude) or the moment of "te testen" (a
  person) from the `get-request` answer. ADR 0169 points 12 and 13, runbook, `docs/WERKWIJZE.md`.
- The hourly run needs the `get-request` answer of every approved melding now; the gate asks for it with "status unknown".
- Old WordPress shop: live by a VPS command on a commit of `develop`, without a release (runbook).
