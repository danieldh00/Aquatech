# Bulk bewerken: ingangsdatum en alles binnen filter (TAK-0092)

1. **Wat er staat:** bij "Prijzen wijzigen" kan een ingangsdatum voor de inkoopprijs worden gekozen (tabel `article_cost_changes`, uurlijkse ronde `ArticleCostChanges::applyDue`, verkoopprijs op factor volgt bij ingang). `GET /api/articles/ids` geeft alle artikelen binnen het filter (max 500); de lijst toont "Kies alle N artikelen binnen dit filter". Categorie en voorraadbeheer in bulk bestonden al.
2. **Wat nog niet:** actie %, afbeelding, merk in bulk en een overzicht van geplande inkoopprijswijzigingen (nice to have in de melding).
3. **Keuzes van de bouwer:** een datum geldt alleen voor de inkoopprijs; verkoopprijs en factor wijzigen direct. Eigen tabel naast `supplier_price_changes`, omdat dat per leverancier is.
4. **Handwerk voor de eigenaar:** geen.
