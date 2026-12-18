# Stand 2026-12-17: categorieboom in vijf niveaus (TAK-0140)

- **Vijf niveaus**: `Category::MAX_LEVEL` = 5; filter, bulk, Excel en artikelscherm werken met elk niveau vanaf 2.
- **Migratie 0640**: webshopmenu (gepubliceerd, anders standaard) wordt de eigen boom; bestaande categorieën met dezelfde naam worden hergebruikt, verplaatst en hernoemd naar de menunaam; artikelen zonder categorie krijgen de diepste passende menuplek (zelfde regel als de shop). Overig-producten en verborgen menuknopen worden overgeslagen. Omkeerbaar via `category_tree_imports`.
- **Keuze**: één categorie per artikel. De webshop toont een product nu ook op één plek (de diepste); meerdere categorieën per artikel is een apart datamodel en niet gebouwd.
- Open: de snelle "Nieuwe categorie" op het artikelscherm maakt nog tot drie niveaus aan; dieper gaat via Indeling.
