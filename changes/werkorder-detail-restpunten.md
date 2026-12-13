---
titel: Werkorder: koppentabel, uren en materiaal wijzigen, definitief wissen
---
## Nieuws
- Werkorder toont de afstelling van de koppen (sector, sproeihoek, worp, positie).
- Geboekte uren en materiaal zijn te wijzigen; met het recht Planning kies je bij uren boeken de medewerker.
- Voorraadblok toont per artikel een status (tekort, gereserveerd, afgeboekt) en een knop om alles af te boeken wat gereserveerd staat.
- Een beheerder kan een werkorder definitief wissen; het nummer komt niet terug.

## Changelog
- Frontend: koppentabel, wijzigen van uren en materiaal, medewerker bij uren, status en "alles afboeken" in het voorraadblok, kolomkoppen bij werkstappen.
- Backend: `DELETE /api/admin/workorders/{id}` (recht beheer) wist foto's, uren, materiaal en persoonsgegevens; de lege regel houdt het nummer vast.
