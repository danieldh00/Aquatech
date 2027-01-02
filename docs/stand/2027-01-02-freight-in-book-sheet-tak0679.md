# Freight per unit in the Excel file of Voorraad boeken (Melding: TAK-0679)

- The file already had the column "Transportkosten per eenheid", but the import skipped it. It is read now for a receipt.
- New kind "Transportkosten aanvullen" for receipts that are booked already: same file, no stock movement, sets the freight of the layer.
- Choices: the freight is stored per receipt in whole cents from an amount per unit of up to four decimals; the article shows it per unit in whole cents, as before. The sales price does not follow freight. A line that fits two receipts is never guessed.
- No migration. Not on the page itself: freight is filled in in the file.
- Follow-up: the downloaded file carries the freight per unit of the last receipt in four decimals (`freight_unit`). Left as it is, a receipt keeps the exact estimate; another amount counts as typed.
- The value in the check includes the estimate. A transport cost changed by hand on the article goes before the last receipt.
