# Startgegevens: een nieuwe productie-Hub vullen
Fills a new, empty production Hub once with the articles, suppliers, prices and choices of the test stand.
Where: backend/app/Domains/StartData/, ops/servertaken/0030-productie-vullen.sh, deploy/vps/servertaken.sh (`productie`)
Melding: TAK-0625
ADR: 0192

- `php artisan startgegevens:exporteren` writes JSON lines to a pipe, `startgegevens:inlezen` reads them. Only servertaak 0030 uses them; the export refuses a terminal, because encrypted files are written decrypted.
- `StartDataTables` says what comes along. A new table or setting must be put in one of its lists (StartDataTablesTest).
- The import refuses a Hub with articles, customers or documents, data of another version, and data without its tail. All or nothing.
- Stock numbers start at zero; location, minimum and order quantity come along. The module Webshop is off afterwards.
- Runbook: docs/vps-develop.md, "A production Hub next to the test stand".
