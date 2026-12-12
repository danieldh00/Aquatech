# ADR 0042: Artikelen in en uit Excel, en uit de oude database

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0023 en 0024

## Besluit
- **Eén pagina Import en export** (`/app/artikelen/import-export`, menugroep Artikelen): Excel-export van alle artikelen, het importsjabloon, en artikelen inlezen met eerst *Controleren* en dan *Opslaan*. De knoppen staan niet meer op de artikelenlijst (wens eigenaar). Telling inlezen en prijslijst van een leverancier komen op deze pagina zodra Voorraad en Inkoop hun eindpunten hebben.
- **Zelfde werkwijze als de klantenimport** (ADR 0024): hetzelfde bestand gaat twee keer op (controleren schrijft niets), een bestaand artikel wordt herkend aan de code (zonder hoofdletters), een lege cel laat het artikel staan, per regel een eigen transactie, *Foute regels overslaan*. Gedeelde Excel-hulp: `App\Support\Spreadsheet` (geen tweede bibliotheek).
- **De export heeft dezelfde kolommen als de import**, plus kolommen die alleen informeren (Merk, Soort, Artikelgroep, Voorkeursleverancier, Artikelnr. leverancier, Status). Een bestand uit de export kan dus aangepast en teruggelezen worden; zonder wijziging is elke regel *ongewijzigd*. Bedragen staan in euro's; in de database blijven het centen, en een bedrag met meer dan twee decimalen wordt geweigerd.
- **De import maakt gewone artikelen en wijzigt bestaande.** Artikelgroepen en subartikelen blijven op het scherm: een groep heeft geen eigen prijs, EAN of voorraad (dan een foutmelding), een subartikel volgt zijn groep in eenheid, btw, omzetgroep en categorie. Wijziging van btw, omzetgroep, eenheid of categorie van een groep gaat mee naar de subartikelen, zoals op het artikelscherm. Leveranciers, verpakkingen en voorraad zitten er niet in (Inkoop, het scherm). Oude nummers worden toegevoegd, nooit verwijderd.
- **Dezelfde regels als het artikelformulier** (`ArticleFields`): één bron voor rechten, grenzen, eenheid, EAN en prijsmodus. Bij prijsmodus factor volgt de verkoopprijs meteen (`PriceFactors::reprice`, bron `import`).
- **Hoogstens 1000 regels en 2 MB per bestand** (de grens van de Excel-lezer); splits een groter bestand.
- **Artisan `artikelen:import-oud`** (`--url`, `--schema`, `--dry-run`) neemt eenmalig leveranciers, indeling (categorieën, merken, soorten, eenheden), artikelen met groepen, oude nummers, leveranciersgegevens per artikel en verpakkingen over uit de oude database. Id's blijven gelijk, oude bedragen (euro's met decimalen) worden hele centen, een dubbele code, EAN of oud nummer wordt weggelaten en geteld, en opnieuw draaien laat bestaande rijen met rust. De oude database wordt alleen gelezen. Altijd eerst met `--dry-run`.

## Reden
Eén pagina voor alles wat uit en naar Excel gaat maakt de artikelenlijst rustiger. Dezelfde regels als het formulier voorkomen een tweede, afwijkende invoerweg.

## Gevolg
- **Afbeeldingen en PDF's** uit de oude database komen niet mee (ADR 0041).
- **Voorraad, reserveringen en locatie** komen met het domein Voorraad (blok 0230).
- De import is niet op echte gegevens getest; de test bouwt de oude tabellen na in een tweede schema. Eerst `--dry-run`.
- Omzetlijst: de oude routes `import-excel`, `import-new` (en hun `fields`), `items/:id/image`, `items/:id/documents` en `documents/:id` staan op `omgezet`; de WooCommerce-afbeeldingsimport (`images-import`) en de AI-specificaties uit PDF blijven `open`.
