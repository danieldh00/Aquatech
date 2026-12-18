# Past bij: AI-ronde (Melding: TAK-0106)

1. **Wat er staat:** Artikelen > Import/export > kaart "Past bij opzoeken in bulk" (module gerelateerde-artikelen). Achtergrondronde op de queue (`RelatedLookupRun`, `LookupRelatedJob`, zelfde opzet als de kenmerkenronde): per artikel zonder koppelingen zoekt de eigen AI-sleutel via websearch passende artikelen; `RelatedValidator` bewaart alleen artikelen met een bron die de zoekopdracht echt teruggaf, een bronzin, en een exacte treffer op code, EAN, leveranciersnummer of naam in het assortiment. Eigen koppelingen blijven staan, elk artikel wordt één keer opgezocht (`articles.related_looked_up_at`, migratie 0619).
2. **Grenzen:** dagplafond `relatedAiDailyItems` (eigen teller in `BulkDailyQuota`), 6 starts per uur, stopt bij AI uit/geen sleutel/geen tegoed/plafond; gebruik staat in AI-kosten als "Past bij opzoeken op internet". Hervat na herstart: de jobs staan in de database-queue.
3. **Wat nog niet:** knop "AI-resultaten wissen", knop per artikel, Past bij tonen in de Node-shop.
4. **Keuzes van de bouwer:** `SpecLookupRun` en `AnthropicArticleSpecResearcher` zijn uitbreidbaar gemaakt in plaats van gekopieerd.
5. **Handwerk voor de eigenaar:** geen.
