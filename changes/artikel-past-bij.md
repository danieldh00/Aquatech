---
titel: Past bij per artikel
---

## Nieuws
- [voorraad] Op de artikelkaart kun je nu per artikel of artikelgroep kiezen welke artikelen erbij passen (Past bij, hoogstens 8), als in de oude app.

## Changelog
Backend: tabel `article_related` (migratie 0604), `GET|PUT /api/articles/{article}/related` (module `gerelateerde-artikelen`: schrijven geeft 409 `module_off` als de module uit staat; subartikelen en zichzelf worden geweigerd). Frontend: kaart `ArticleRelated.vue`, verborgen als de module uit staat.
