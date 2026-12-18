# Artikel-AI: instellingen werken, ceiling voor bulk (Melding: TAK-0060, deel 1)

1. **Wat er staat:** het opzoeken van kenmerken gebruikt het model uit `relatedAiModel` (was `aiModel`). Een bulkronde ("alles in één keer") telt tegen het eigen daggebruik `descriptionBulkDailyItems` (`BulkDailyQuota`) in plaats van het algemene `aiDailyLimit`; enkel opzoeken blijft op `aiDailyLimit`. De ronde stopt met reden `daily_limit` als het plafond bereikt is.
2. **Wat nog niet:** beschrijvingen schrijven door AI met tekstlog en terugzetten van de vorige tekst (deel 2); PDF-kenmerken in de bulkronde.
3. **Keuzes van de bouwer:** bulk-plafond per dag in de cache (Europe/Amsterdam), zoals `AiDailyQuota`; geen migratie.
4. **Handwerk voor de eigenaar:** geen.
