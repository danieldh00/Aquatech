# Subartikelen onder een hoofdproduct (Melding: TAK-0081)

1. **Wat er staat:** knop "Onder hoofdproduct zetten" in de selectiebalk (nieuw of bestaand hoofdproduct, variantnaam per artikel met voorstel, volgorde slepen of met pijlen, sorteren op prijs/naam). In een hoofdproduct: slepen om te ordenen, "+ Bestaand artikel toevoegen", Losmaken en Verplaatsen per subartikel. Server: `POST /api/articles/{id}/link-items`, `PUT /{id}/sub-items/order`, `POST /{id}/regroup`; `POST /api/articles/merge` bewaart de gekozen volgorde. Migratie 0172 (`articles.sub_sort`).
2. **Wat nog niet:** 301-doorverwijzing van oude losse artikel-URL's, "Koppel subartikelen" bij + Artikel en het meenemen van merk en afbeelding naar een nieuw hoofdproduct.
3. **Keuzes van de bouwer:** een volgorde van 0 betekent "niet gezet" en komt achteraan; de webshopfeed volgt de nieuwe volgorde, de Node-keuzelijst is niet apart gecontroleerd.
4. **Handwerk voor de eigenaar:** geen.
