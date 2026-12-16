---
titel: Nieuw subartikel via het artikelscherm
---

## Nieuws
- [voorraad] "+ Nieuw subartikel" bij een hoofdproduct opent nu het scherm Nieuw artikel: hoofdproduct, categorie, soort en leveranciers staan al ingevuld, je vult alleen de waarden (bijvoorbeeld diameter) en de prijzen in. De code volgt dezelfde regel als altijd.
- [voorraad] Het losse formulier "Subartikel toevoegen" onderaan het hoofdproduct is weg.

## Changelog
Melding: TAK-0137 (deel B). `ArtikelView.vue` leest `?groep=<id>`, maakt het concept via `POST /api/articles/{groep}/sub-items` en kopieert de leveranciers van de groep. `ArticleSubItems.vue` krijgt de knop en verliest het inline formulier.
