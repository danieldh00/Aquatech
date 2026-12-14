# Kruimelpad in de kopbalk

1. **Wat er staat:** de kopbalk toont een kruimelpad (groep, kop, pagina, record), afgeleid van de zijbalk en het Beheer-menu in `src/breadcrumbs.ts`. Detailschermen (artikel, factuur, offerte, inkooporder, werkorder, klant, bestelling, retour) noemen hun record via `useRecordLabel`. Op smal scherm blijven de laatste twee stappen over. Op het artikelscherm staat Verpakkingen over de volle breedte.
2. **Wat nog niet:** overige detailschermen tonen "Details" tot ze `useRecordLabel` aanroepen; de zijbalk markeert het artikelscherm niet als huidige pagina.
3. **Keuzes van de bouwer:** `useRecordLabel` staat in `composables/useSubmit.ts`, zodat de build geen extra chunk aan de preload-lijst van de hoofdbundel toevoegt (budget 50 KB).
4. **Handwerk voor de eigenaar:** geen.
