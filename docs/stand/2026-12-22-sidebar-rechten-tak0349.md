# Missing sidebar on the VPS: database rights (TAK-0349)

## What is there
- Cause: servertaak 0017 dropped schema `hub` and with it the default privileges of `10-roles.sh`. Table `customer_notes` (0652) was the first table created after that restore, so role `app` could not read it. `/api/me` answered 500: no sidebar, and no customer screen in the mobile app.
- Migration 0654 restores the rights on existing and future tables. It runs by itself with the next update; no server task is needed.
- Servertaak 0017 sets the default privileges again, so a next copy does not have the problem.

## Choices of the builder
- Number 0654 because 0653 is used by the open branch of TAK-0338.
- The audit log stays append-only for `app`: 0017 had granted UPDATE and DELETE again (the trigger of 0006 still refused them).

## Manual work for the owner
- Merge develop to master, so the VPS gets the migration.
- After that the module part Klantnotities can go back on at the VPS (Beheer > Modules); it was switched off there on 2026-12-22 as a stopgap.
