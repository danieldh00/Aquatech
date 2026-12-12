# Stand 2026-12-12: prijsfactoren overnemen en etiketten

## Gedaan
- **Prijsfactoren overnemen** (ADR 0110, geen migratie): `LegacyPriceFactorImport` zet de oude `priceFactors` (standaardfactor, afronding, per leverancier, per categorie) in de prijsinstellingen, alleen waar nog niets staat, en rekent de verkoopprijzen opnieuw. Draait aan het eind van `artikelen:import-oud --auto` (uitkomst in `priceFactorsImport`). Leveranciers hielden hun id; een categorie wordt gevonden op de naam uit het oude webshopmenu of op de slug van de categorienaam, de rest wordt overgeslagen en geteld. `priceFactors` staat nu op `elders` in `LegacySettingsMap`.
- **Etiketten** (ADR 0111, geen migratie): sjablonen in Beheer > Etiketten (`PUT /api/articles/label-templates`, recht `beheer`), etiketten-PDF per artikel (`POST /api/articles/labels`, recht `voorraad`, module *Etiketten*), kaart *Etiketten* op de artikelpagina. EAN-13/EAN-8/Code 128-encoder zonder dependency. `PdfDocument` accepteert een eigen paginaformaat. De oude sjablonen komen mee bij de instellingenstap (`labelTemplates` is `overgenomen`).
- Tests: `BarcodeTest`, `LabelsTest`, `LegacyPriceFactorImportTest`, uitbreiding `ImportLegacySettingsTest`; `EtikettenView.spec.ts`, `ArticleLabels.spec.ts`; e2e layout en axe voor het nieuwe scherm.

## Volgt
- Een voorbeeld van de streepjescode in de etiketkaart (de oude SVG-weergave) en etiketten voor meerdere artikelen tegelijk vanuit de lijst: de API kan het al (`items` is een lijst), alleen het scherm nog niet.
- Categoriefactoren die niet automatisch aan een categorie te koppelen waren: de beheerder zet ze met het prijsfactorscherm.
