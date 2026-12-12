# ADR 0076: Plannerschermen in de SPA: zelfde plan-API, oude plannercode als module, Excel in de browser

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0075 (plannen en rekenkern), ADR 0014 (snelheid)

## Besluit
- **Plan-API met het contract van de oude app** (`/api/plans`, camelCase, lijst onder `items`, de tekening in `data` met de achtergrond erin). Het plannerscherm wordt de bestaande plannercode (editor, herkennen, simulatie) als ES-modules in een Vue-scherm; met hetzelfde contract blijft die code ongewijzigd en houden oud en nieuw dezelfde uitkomst. Rechten zoals oud: `plannen` (eigen plannen), `plannen.alle` (alle plannen), `plannen.goedkeuren` (goedkeuren), `beheer` (verwijderde plannen, historie, definitief wissen, sproeierbibliotheek wijzigen). Alles achter module `beregening` (uit = 409 `module_off` bij schrijven).
  - Afgewezen: een nieuw snake_case-contract met een vertaallaag in de planner (twee vormen van hetzelfde plan, kans op verschillen bij opslaan).
- **Historie per plan** (migratie 0572 `plan_history`): wie wat deed (aangemaakt, bijgewerkt, ter controle, goedgekeurd, heropend, verwijderd, ingediend), met samenvatting en een kopie van de tekening zonder achtergrond. Bijwerken door dezelfde gebruiker binnen 30 minuten wordt één regel (zoals oud). Definitief wissen leegt ook titel, samenvatting en kopie in de historie (AVG); de regels zelf blijven als spoor. Geen FK naar `plans`, zodat het spoor een gewist plan overleeft.
- **Goedkeuren**: een klant of medewerker zonder `plannen.goedkeuren` die een goedgekeurd plan wijzigt zet het terug op `ter_controle`; een goedkeurder houdt de goedkeuring. Een wijziging via de AI-koppeling zet het altijd terug (ADR 0075).
- **Invoer van de tekening** wordt gecontroleerd waar hij later als HTML of attribuut terugkomt: id's alleen `[A-Za-z0-9_-]`, kleuren alleen `#rgb`/`#rrggbb(aa)`; hoogstens 7 MB per plan (achtergrond inbegrepen).
- **Beheer > Sproeiers** rekent met de kern zelf (`sprinklerlib.js` in de browser): de tabellen tonen precies wat de planner gebruikt. Excel downloaden en inlezen gebeurt in de browser met ExcelJS (zelfde bestand als oud, als vendorbestand in `frontend/public/vendor/`, alleen geladen bij gebruik, geen npm-pakket). De server controleert de regels opnieuw met dezelfde kern (`PlanKernel::sanitizeLibrary`) en bewaart alleen afwijkingen van de standaard.
  - Afgewezen: Excel op de server lezen met de bestaande lezer (leest één blad; de bibliotheek heeft er drie) of een nieuwe dependency.
- **Overgang**: tot het plannerscherm in de SPA staat, opent *Openen* in het Plannenoverzicht `/app/beregening/` (nog de oude planner). De nieuwe stack is pas live na golf 3 en het plannerscherm volgt in de volgende PR van deze golf, dus er draait nooit een combinatie van nieuw overzicht en oude planner op echte gegevens.

## Gevolg
- Nieuwe vendormap `/app/vendor/` in nginx (statisch, een week cache, zelfde beveiligingskoppen als de SPA).
- Het domein in de oude app (planner, plannenoverzicht, sproeiers, planopslag) is bevroren (`docs/omzetting/bevroren.json`).
- Nog niet in deze stap: het plannerscherm zelf, plan herkennen (AI met de eigen sleutel van de organisatie, lokale herkenning), tekening indienen zonder account en de planner-catalogus voor de shop. Daarvoor moet de CSP van de SPA ruimer (workers, blob-afbeeldingen, WebAssembly voor de tekstherkenning); dat besluit volgt in die PR.
