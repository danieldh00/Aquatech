# Files with receipts and freight (TAK-0677)

What it delivers: several files per receipt, purchase order and freight invoice, in the blocks Inkoop and Vracht. See docs/features/stock-files.md.

Choices:
- One table `stock_files` with exactly one owner per file. A booking of Voorraad boeken has no row of its own, so its batch key is the owner.
- The single document per order (TAK-0021) is merged into it: migration 0710 copies the rows, the old routes are gone. Two places for the same paper would confuse.
- Files of a freight invoice show at its receipts and order as well, so nobody adds them twice.
- Without the right for purchase prices nothing shows, not even a count.

Not yet: dropping the table `purchase_order_documents`. It stays one release as a way back and goes in a later migration.

Work for the owner: none.
