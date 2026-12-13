# Stand 2026-12-13: artikelen onder hun oude webshopcategorie in de proefshop

- Wat er staat:
  - In de proefshop stonden alle 400 artikelen onder "Overig": in de nieuwe stack heeft nog geen artikel een eigen categorie (die deelt de eigenaar met de hand in, TAK-0005).
  - De overname bewaart nu per gepubliceerd artikel de namen van zijn oude webshopcategorie (eerst de categorieën van het gekoppelde webshopproduct, anders het oude veld Webshopcategorie) in `shop_article_terms.legacy_category_names` (migratie 0545, alleen weergave). Eén keer, instelling `shopCategoryNamesImport`, in `webshop:import-oud --auto` na de webshopvoorwaarden.
  - De catalogus-API geeft `legacy_category_names` alleen mee als het artikel geen eigen categorie heeft. De Node-shop in API-stand plaatst het artikel daarmee in het menu, zoals de oude shop deed.
  - De artikelcategorie (`category_id`) blijft leeg: niets wordt vastgelegd of geraden. Zodra een artikel een eigen categorie krijgt, wint die.
- Wat nog niet: de kolom opruimen zodra alle artikelen een eigen categorie hebben (na TAK-0005).
- Keuzes van de bouwer: apart veld bij de webshopvoorwaarden in plaats van de artikelcategorie te vullen (keuze eigenaar: alleen tonen, niet vastleggen). Hoogstens 10 namen van 120 tekens per artikel.
- Handwerk voor de eigenaar: geen. De proef haalt de nieuwe images binnen een kwartier zelf op; de start neemt de namen mee.
