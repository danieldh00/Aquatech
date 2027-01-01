---
titel: Subartikelen vergelijken met de PDF
bump: minor
---

## Nieuws
- [artikelen.bewerken] Plak je fabrikantnummers bij Subartikelen en heeft het hoofdproduct een PDF, dan zie je per rij als een nummer volgens de PDF bij een andere variant hoort. Na "Opslaan" krijgt het blok "Specificaties" een voorstel uit de PDF.
- [artikelen.bewerken] Varianten die wel in de PDF staan maar nog niet in het systeem, staan nu onderaan dezelfde lijst Subartikelen, met "Toevoegen" en "Niet voeren".

## Changelog
- Melding: TAK-0643. `POST /api/articles/{id}/documents/variants` geeft ook `numbers` en `pdf`. Het losse blok met ontbrekende varianten is vervallen; de rijen staan in `ArticleSubItems.vue`.
