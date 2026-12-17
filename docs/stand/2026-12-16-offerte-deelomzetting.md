# Offerte deelomzetting, aanbetaling, documentketen (Melding: TAK-0144, TAK-0145)

- Done: partial quote conversion (migration 0639), deposit deducted once over order and quote invoices (`QuoteDeposits`), confirmation PDF + deposit invoices attached, "Uw offerte" on confirmation and invoice, document chain on quote/order/work order/invoice/shipment; article list filter "Laten leveren door leverancier".
- Known: order invoices in prices incl. VAT round per unit (existing behaviour), so a split order can differ a few cents from the quote total; the deposit itself is deducted exactly. Per-shipment invoices with a deposit line log the existing "wijkt af van het besteltotaal" warning.
- TAK-0143: drag with insertion slots + header drop zone (checked in real Chromium with 2 and 4 rows), grouped search in the article list, manual merge card. ArticleSubItems wiring follows once PR 1063 is merged.
