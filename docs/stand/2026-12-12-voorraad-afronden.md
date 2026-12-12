# Stand 2026-12-12: voorraad afronden (telstaat, telformulier en telrapport)

## Wat er staat
- **PDF-schrijver** `App\Support\Pdf` (`PdfDocument`, `PdfFont`, `PngImage`) en `Settings\DocumentFrames` voor kop en voet uit de documentopmaak (ADR 0031). Instelling `quoteProfile` (bedrijfsgegevens) staat in het register; een scherm erbij volgt met Offertes.
- **Telling:** `GET /api/stock-counts/{telling}/statement.pdf[?only=differences]`, `form.pdf[?location=]` (blind), `report` (JSON) en `report.xlsx`. Knoppen op het scherm Telling.
- **Telling uit Excel:** `POST /api/stock/count-import` neemt het xlsx-bestand (multipart `file`); blok *Telling importeren* op de pagina Import en export (`CountImportCard`).
- **Omzetlijst:** `report`, `telstaat.pdf` en `telformulier.pdf` staan op `omgezet`.

## Wat nog niet
- Tellen in de orderpick-app en reserveren op werkorders (golf 4).

- Een voorraadlijst-export met de kolommen *Geteld aantal* enz. om in te vullen (het blok legt de kolomnamen uit; de artikelexport heeft die kolommen niet).

## Handwerk voor de eigenaar
- Geen.

## Reserveren voor de webshop
`StockOrderStock` reserveert bij het plaatsen van een webshopbestelling (ADR 0032) en geeft vrij bij annuleren of een verlopen betaling. Afboeken bij verzenden volgt met orderpick.
