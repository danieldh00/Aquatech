# Moving article data and stock to the production Hub, prepared (TAK-0687)
- Server task 0033 brings the article data and stock of production up to date with the test stand, by id, with a trial, a back-up and a way back (ADR 0200). VPS task 019 is only the trial.
- Tried in a sandbox with two databases, two app keys and a database user with the rights of production: trial, refusal, move, second run and way back.
- Not yet: nothing was moved. The move gets its own VPS task after the owner's yes; switching off the test stand is a separate step.
- No migration.
- For the owner: link Google Drive in production before the move; say yes to the trial, and later to the move.
