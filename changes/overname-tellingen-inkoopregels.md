---
titel: Voorraadtellingen en inkoopregeldetails uit de oude app overnemen
---

## Nieuws
- [voorraad] Voorraadtellingen uit de oude app (ook een lopende telling) komen nu mee naar de nieuwe app, met hun regels en invoer.

## Changelog
TAK-0098 (deel 1): `tellingen:import-oud --auto` (stap `tellingen` in de overname, setting `stockCountImport`) neemt `stock_counts`, `stock_count_lines` en `stock_count_entries` over met dezelfde id's; herhaalbaar, een tweede lopende telling of een tweede jaartelling van hetzelfde jaar wordt overgeslagen. De inkoopimport neemt voortaan ook de fabrikantsnaam en de notitie van een orderregel mee (alleen bij een nieuwe inkoopimport; bestaande regels worden niet aangepast). Nog open in TAK-0098: inkooporder-documenten, planhistorie, AI-gebruik, eigen eenheden, auditlog, een laag, zakelijke kortingen en prijsfactor per categorie.
