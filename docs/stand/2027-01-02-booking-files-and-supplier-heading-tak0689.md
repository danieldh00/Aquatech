# Files without a receipt and the supplier heading (TAK-0689)

What it delivers: two fixes from the review of a release, and one found while testing them.
- Voorraad boeken: a file that only changes other fields books no receipt, so the card for files stays closed and chosen files wait. The answer of the booking now has `receipts`.
- Import of new articles: a column "Leverancier" with the name no longer counts as the supplier number. The template says "Nummer leverancier"; files with "Leveranciersnummer" or "Leverancier (nummer)" still work.
- The screen of that import refused every answer of the server since 1.151.2, because it expected the fields `hidden` and `sheet` of the other import. They are optional now.

Work for the owner: none.
