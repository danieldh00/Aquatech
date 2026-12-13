# Stand 2026-12-13: specificaties uit PDF (Artikelen)

## Wat er staat
- `POST /api/articles/{article}/documents/specs`: leest alle PDF's van de artikelgroep/het artikel met de AI van de organisatie (`ArticleSpecReader`, `AnthropicArticleSpecReader`, dienst `ArticleSpecReading`, naar het voorbeeld van `SupplierDocumentReading`). `SpecValidator` houdt alleen kenmerken met bronbestand, bronzin en alle getallen uit de bronzin; bestaande namen worden nooit overschreven (max. 50). Een subartikel volgt zijn groep (422 `sub_article`).
- Knop in de kaart Afbeelding en PDF's (`ArticleMedia.vue`) met lijst van de specificaties.
- Excel-export van de mutaties (`GET /api/stock/movements/export`, knop op Mutaties).

## Wat nog niet
- Bewerken van specificaties in het artikelformulier (verwijderen vraagt nu een volledige save), Past bij, AI-omschrijvingen, bulkrun als achtergrondtaak.
