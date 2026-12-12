# Stand 2026-12-12: artikelen afronden (golf 2)

## Wat er staat
- **Pagina Import en export** (`/app/artikelen/import-export`): Excel-export van alle artikelen, importsjabloon met uitlegblad, artikelen inlezen met controle vooraf. ADR 0042.
- **Afbeelding en PDF's per artikel** op het artikelscherm: één afbeelding (verkleind in de browser, metadata verwijderd op de server) en tot vijf PDF's, elk met een vlag *Tonen op de productpagina*. Migratie 0163. ADR 0041.
- **Tenant-testen** per routegroep van Articles en Suppliers (een id van een andere organisatie is 404, een id in een body is 422).
- **Artisan `artikelen:import-oud`**: leveranciers, indeling en artikelen uit de oude database (veilig opnieuw te draaien, `--dry-run`).

## Wat nog niet
- Afbeeldingen en PDF's uit de oude database (versleuteld met de oude sleutel): opnieuw uploaden.
- Telling inlezen en prijslijst van een leverancier op de pagina Import en export: komt met Voorraad en Inkoop.
- Bestaande codes omzetten, samenvoegen tot een artikelgroep, etiketten, specificaties uit een PDF (AI): `open` in de omzetlijst.

## Keuzes van de bouwer
- Geen tweede Excel-bibliotheek: de hulp uit de klantenimport (`App\Support\Spreadsheet`) is hergebruikt.
- Hoofdbundel staat op 50,0 KB van 50: de kaart voor afbeelding en PDF's wordt met een gewone `import()` geladen (`defineAsyncComponent` kostte 0,7 KB in de hoofdbundel). Het volgende menupunt past er niet meer bij: de thread die de navigatie lazy maakt moet dat eerst afronden.

## Handwerk voor de eigenaar
- Geen. De migratie draait bij de uitrol mee. Bij de overgang: `php artisan artikelen:import-oud --dry-run`, bekijk de aantallen, en draai het dan zonder `--dry-run`.
