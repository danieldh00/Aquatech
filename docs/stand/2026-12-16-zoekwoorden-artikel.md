# Zoekwoorden per artikel (Melding: TAK-0039, deel 1)

1. **Wat er staat:** veld Zoekwoorden (komma-gescheiden, max. 500 tekens) bij Webshop-gegevens van een artikel (migratie 0607, `shop_article_terms.keywords`). De catalogus-feed voegt ze als zoeknamen toe aan `aliases` van artikel en artikelgroep; de bestaande webshopzoekfunctie vindt ze zo, een subartikel via de woorden van zijn groep. Nergens getoond.
2. **Wat nog niet:** AI-concept voor zoekwoorden en meta-omschrijving als zin, eenmalige migratie van bestaande kommalijsten in de meta-omschrijving met voorvertoning, kolom Zoekwoorden in Excel-export/import, en treffers op naam vóór treffers op zoekwoord.
3. **Keuzes van de bouwer:** geen aparte zoekindex; hergebruik van het `aliases`-pad (geen tweede zoeklogica).
4. **Handwerk voor de eigenaar:** geen.

5. **Deel 2 (omzetten):** Beheer > Webshop > Zoekmachines > Zoekwoordenlijsten omzetten toont eerst per artikel wat er verandert (omschrijving met komma's en zonder ". " wordt Zoekwoorden, bestaande woorden blijven, max. 500 tekens) en zet dan om; zinnen blijven staan. `GET|POST /api/webshop/keyword-lists`, recht `voorraad`. Nog niet: AI-concept en Excel-kolom.
