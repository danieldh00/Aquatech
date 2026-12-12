# ADR 0110: Prijsfactoren uit de oude app overnemen

**Status:** geldig · **Besluit van:** de bouwer (uitwerking van ADR 0023 en ADR 0085) · **Vult aan:** ADR 0023 (prijsfactor), ADR 0042 (artikelen overnemen), ADR 0085 (instellingen overnemen)

## Context
Het prijsfactorscherm van de nieuwe app bestond al (ADR 0023), maar de oude instelling `priceFactors` (standaardfactor, afronding, factoren per webshopcategorie en per leverancier) stond nog geparkeerd in het archief `legacySettings`.

## Besluit
- **Geen migratie en geen nieuwe tabel:** de waarde gaat naar `price_settings`, `suppliers.price_factor` en `item_categories.price_factor`.
- **Eigen stap na de artikelen:** `LegacyPriceFactorImport`, aangeroepen aan het eind van `artikelen:import-oud --auto` (leveranciers en categorieën moeten er eerst zijn). De uitkomst staat in de interne instelling `priceFactorsImport`; zonder archief van de instellingenstap wacht de stap tot de volgende start, een fout stopt de start nooit. Idempotent.
- **Alleen vullen waar nog niets staat:** de standaardfactor alleen als die leeg is, de afronding alleen als ze nog de standaard is, een leverancier- of categoriefactor alleen als die leeg is. Wat in de nieuwe app is ingesteld wint altijd. Een factor buiten 0,1 tot 50 wordt overgeslagen.
- **Leveranciers** hielden hun id bij de import (ADR 0042): de oude `supplierId` is direct de nieuwe. Een onbekende leverancier wordt overgeslagen en geteld (`suppliers_skipped`).
- **Categorieën:** de oude factor hing aan een slug van het webshopmenu, de nieuwe app heeft eigen artikelcategorieën zonder slug. Een slug wordt gevonden op de naam van het knooppunt in het oude gepubliceerde menu (`shop_content`, sleutel `menu`) of op `Str::slug` van de naam van een categorie; alleen een eenduidige treffer telt. Geen treffer of meer dan één: overgeslagen en geteld (`categories_skipped`), zodat de beheerder die factor met het prijsfactorscherm zelf zet.
- **Daarna opnieuw rekenen** zoals na het opslaan van het scherm (`PriceFactors::reprice`, elke wijziging in het auditlog met bron *overname uit de oude app*) en één auditregel `articles.price_settings_imported` met de tellingen.
- Status in `LegacySettingsMap`: `priceFactors` is `elders` (stap Artikelen).
