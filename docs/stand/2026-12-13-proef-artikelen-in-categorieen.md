# Stand 2026-12-13: artikelen in de juiste webshopcategorie na de overname

- Wat er staat: oude artikelen zonder eigen categorie (`stock_items.category_id` leeg, de ~400 die nog ingedeeld moesten worden) stonden in de oude shop via de categorie van het gekoppelde WooCommerce-product of het oude veld "Webshopcategorie". Die bron nam de overname niet mee, dus op de nieuwe API stond alles onder Overig. `LegacyCategoryPlacement` zet zo'n artikel in de categorie (niveau 2 of dieper) met dezelfde naam; het oude menu levert de voorouders van een diepe menunaam. Eén keer per start (`articleCategoriesImport`) in `artikelen:import-oud --auto`, ook als de artikelen er al stonden.
- Wat nog niet: artikelen waarvan geen naam past blijven zonder categorie (geteld als `unmatched`); die deelt de eigenaar in via het filter "Zonder categorie".
- Keuzes van de bouwer: koppelen alleen op naam en alleen bij één treffer (bij dubbele namen alleen onder een ouder die ook genoemd wordt); een artikel met een eigen categorie wordt nooit gewijzigd.
- Handwerk voor de eigenaar: geen. De proef haalt de nieuwe images zelf op en deelt bij de start in.
