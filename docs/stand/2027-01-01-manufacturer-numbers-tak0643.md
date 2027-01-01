# Manufacturer numbers in the Subartikelen list (Melding: TAK-0643)

- Part 1: own field `articles.manufacturer_code` (migration 0700), pasting a column from Excel in the Subartikelen list, new rows for the
  surplus, check on existing numbers, save all or nothing.
- Part 2 (next PR): the missing variants from the PDF (TAK-0639) inside this list, the check of a number against the PDF, and the
  proposal for the specifications after saving.
