---
titel: Overal dezelfde indeling van schermen
---

## Nieuws
- Facturen, Debiteuren, Visma en Factuurinstellingen hebben nu dezelfde kop en tabbalk, en de titel staat altijd bovenin.
- Kaarten (zoals in Beheer > Archief) hebben overal dezelfde ruimte tussen formulier, knoppen en tabel.
- De knop "Bestand kiezen" heeft overal het uiterlijk van de app.

## Changelog
Frontend: `UiCard` body is a flex column with a 12 px gap; global `input[type=file]::file-selector-button` style in main.css; invoice tabs share `INVOICE_TITLE`/`INVOICE_SUBTITLE` header above `SalesTabs`; the Facturen nav item covers `/facturen/*` so the top bar title shows on every tab.
