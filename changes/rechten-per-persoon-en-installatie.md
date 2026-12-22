---
titel: Rechten per persoon, menu Installatie en menuknop in de planner
bump: minor
---

## Nieuws
- [beheer] Eén persoon kan nu meer of minder mogen dan zijn rol. Kies de persoon in Beheer > Gebruikers: je ziet meteen alle rechten, met "+ extra" of "− beperkt" waar hij afwijkt van de rol.
- [beheer] Inkoop, inkoopprijzen, marges en nacalculatie zijn alleen nog voor Beheerder. Beheerder kan altijd alles, op pc en telefoon.
- [beheer] De verkoopprijs van een artikel en de bedragen van een project (met het uurtarief) zet je nu apart aan of uit.
- [voorraad.inzien] Wie voorraad mag bewerken, boekt een ontvangst zonder prijs. Die telt mee tegen de huidige inkoopprijs.
- [werkorders.inzien, planning.inzien, plannen.inzien] "Planner & werk" heet nu "Installatie". Klik erop voor een startpagina met wat er vandaag en deze week gepland is en welke offertes met akkoord nog een werkorder nodig hebben.
- [plannen.inzien] In de Beregeningsplanner open je het hoofdmenu met de knop "Menu" linksboven. De tekening krijgt de volle breedte.

## Changelog
- Rechten per persoon (ADR 0171, Melding: TAK-0350): `users.rights_added` en `users.rights_removed` (migratie 0655) naast de rol; rechtenpagina per gebruiker met dezelfde editor als Rollen.
- `Rights::ADMIN_ONLY`: domein Inkoop, inkoopprijzen, marges en nacalculatie alleen voor Beheerder, ook bij opslaan, bij bestaande rollen en in exports, imports, app en AI-koppeling. Sjabloon "Inkoper" vervalt.
- `gegevens.verkoopprijzen` gesplitst in `gegevens.artikelprijzen` en `gegevens.projectbedragen`.
- Ontvangst zonder prijs met `voorraad.bewerken`; prijskolommen in een import van een medewerker worden geweigerd.
- Menugroep Installatie met startpagina `/app/installatie` en `GET /api/installation` (Melding: TAK-0351).
- Planner zonder icoonbalk: knop "Menu" met het hele hoofdmenu als paneel, ook Beheer en Vracht (Melding: TAK-0352).
