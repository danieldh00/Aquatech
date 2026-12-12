# Stand: artikelen in bulk en tellijst (2026-12-12)

Gedaan (Melding: TAK-0009, TAK-0014, TAK-0029):
- `POST /api/articles/bulk`: acties archive, restore, set (categorie, eenheid, voorraadbeheer), maximaal 500 id's, per artikel een reden als het blijft staan; een artikelgroep wordt alleen gearchiveerd als er geen actief subartikel buiten de selectie overblijft; audit `articles.bulk`.
- Artikellijst: selectiekolom, alles kiezen, balk `ArticleBulkBar`.
- `GET /api/stock/count-sheet?category=`: Excel-tellijst (code, naam, categorie, eenheid, locatie, voorraad, kolommen om in te vullen); knop in `CountImportCard`.

Bewust niet: prijsvelden in bulk (komt in de geld-PR), geen nieuwe migratie.

Lokaal niet gedraaid: backend-tests, Pint en PHPStan (composer-install lukt niet in de sandbox); CI is leidend.
