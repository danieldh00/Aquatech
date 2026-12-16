# Meet-ID's voor Google Analytics en Clarity (Melding: TAK-0062)

1. **Wat er staat:** Beheer > Webshop > Zoekmachines heeft een kaart "Meten": Google Analytics-ID (`G-…`) en Clarity-project-ID. `GET|PUT /api/webshop/measurement` (recht `beheer`, audit `webshop.measurement_updated`), ongeldige ID's worden geweigerd (422), leeg wist een ID. `GET /api/shop/content` geeft `measurement: {analytics_id, clarity_id}`; een ID komt alleen mee als de module (Beheer > Modules, `webshop-analytics` / `webshop-clarity`) aan staat en de ID is ingevuld, anders `null`. Instelling `shopMeasurement`. Geen migratie.
2. **Wat nog niet:** de Node-shop leest `measurement` nog niet (alleen de bestaande `features`-vlaggen); toestemmingsbanner ongewijzigd (buiten scope).
3. **Keuzes van de bouwer:** aan/uit blijft de modulesschakelaar (één waarheid); de IDs staan in een eigen instelling zodat de oude `shopAnalytics`/`shopClarity` uit het archief niet botsen.
4. **Handwerk voor de eigenaar:** de ID's invullen bij livegang en de modules aanzetten.
