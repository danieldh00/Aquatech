# Startgegevens: een nieuwe productie-Hub vullen en later bijwerken
Fills a new, empty production Hub once with the articles, suppliers, prices and choices of the test stand, and brings its article data and stock up to date once it is in use.
Where: backend/app/Domains/StartData/, ops/servertaken/0030-productie-vullen.sh, ops/servertaken/0033-artikelen-overnemen.sh, backend/app/Domains/Stock/StockTakeover.php, deploy/vps/servertaken.sh (`productie`)
Melding: TAK-0625, TAK-0687, TAK-0694
ADR: 0192, 0200

- `php artisan startgegevens:exporteren` writes JSON lines to a pipe, `startgegevens:inlezen` reads them. Only servertaak 0030 uses them; the export refuses a terminal, because encrypted files are written decrypted.
- `StartDataTables` says what comes along. A new table or setting must be put in one of its lists (StartDataTablesTest).
- The import refuses a Hub with articles, customers or documents, data of another version, and data without its tail. All or nothing.
- Stock numbers start at zero; location, minimum and order quantity come along. The module Webshop is off afterwards.
- Runbook: docs/vps-develop.md, "A production Hub next to the test stand".

## A Hub in use (servertaak 0033)
- `php artisan artikelgegevens:exporteren` and `artikelgegevens:overnemen [--proef] [--vervangen]`, again only through a pipe. Rows are matched on id: new, different and deleted ones follow the other Hub. Every row and all stock is compared at the end; not equal means nothing is kept.
- Comes along: the tables of `ArticleDataTables` and the stock with its value. Stays out: roles, settings, quote terms, customers, orders, purchase orders, stock history, reservations, files with receipts, website and mail.
- Stock is booked as one movement "Voorraad overgenomen uit een andere Hub" per article, and what was left in the old purchase layers leaves with a cost line, so the value on an earlier date stays; freight that came from an invoice becomes freight entered by hand.
- Stops on: another version, data without its tail, own changes and deletions here (unless `--vervangen`), an open count here, a deleted row that a document here still uses.
- The report also names what to look at first: an open count or open purchase orders on the other side, and articles whose stock was moved there by orders or work orders (often tests).
- A new unique column in one of these tables needs a line in `ArticleDataTables::LET_GO` (ArticleDataTakeoverTest).
- Runbook: docs/vps-develop.md, "Article data and stock to production once more".
