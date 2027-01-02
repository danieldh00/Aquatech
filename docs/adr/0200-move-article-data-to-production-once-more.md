# ADR 0200: Article data and stock go to the production Hub once more, by id

**Status:** accepted · **Date:** 2027-01-02 · **Extends:** ADR 0192 (a production Hub next to the test stand) · Melding: TAK-0687

## Context
The production Hub was filled from the test stand with stock at zero (ADR 0192). After that, articles, prices, suppliers and stock were still
entered on the test stand, while production came into use: it has requests, mailboxes, users and a website. Filling again is not possible,
because that needs an empty Hub. After this move everything is entered in production only.

## Decision
1. **Match on id.** The first fill kept the ids, so a row is the same row in both Hubs. New rows are added, different ones replaced, and rows
   the test stand no longer has are deleted. The tables are those of `StartDataTables`, without quote terms; roles and settings stay out.
2. **Compare by fingerprint.** The test stand first sends a hash of every row. Production writes only what differs, and at the end compares
   every row and all stock again. Not equal means nothing is kept: it is one transaction.
3. **Stock as a count.** An article gets one movement to the new quantity, and the open purchase layers with price, freight and date. The
   history of the test stand stays there, because its orders and purchase orders do too.
4. **Own work is not lost silently.** What was changed or deleted in production after both were equal stops the run, unless `--vervangen` is given. A deletion
   is found by the date the row was made on the test stand, not by the names of audit events. A row
   that a document in production uses is never deleted, and an open stock count stops the run; there is no option around those two.
5. **The trial is the real run, rolled back.** So it meets the same errors. It is VPS task 019 and writes nothing on the server.
6. **The move itself is not in the list of open tasks.** The list is started as a whole; this step waits for the owner, with the result of the
   trial in front of him.
7. **Two ways back.** A back-up of the whole database, and an encrypted copy of only the article data and stock. `--terug` uses the second, so
   requests and customers of after the move stay. After it production is its old self, so its own changes of before the move count again.

## Alternatives
- Restore the database of the test stand in production: overwrites requests, users, settings and the website.
- Excel import: has no pictures, documents, specifications or purchase layers, and matches on a code that may have changed.
- Keep both in step for a while: two places to enter the same thing is what this ends.

## Consequences
- Nobody can change articles or stock in production during the run (under a minute in a trial with 3000 articles and 800 pictures). Reading,
  the website and requests go on. An order that books stock waits at most for the end of the run.
- Both Hubs must have the same migrations. Stock on a date before the move shows production's own history.
- The code can go when the test stand is no longer used as a source.
