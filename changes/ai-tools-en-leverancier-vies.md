---
titel: Toolsoverzicht AI-koppeling en btw-controle bij leveranciers
---

## Nieuws
- [beheer] Op het scherm AI-koppeling staat voor beheerders nu een overzicht van wat een AI-app kan: per tool de soort, het vereiste recht en of hij beschikbaar is.
- [voorraad] Bij een leverancier kun je het btw-nummer controleren met VIES. Het resultaat, de datum en de naam die VIES kent blijven bij de leverancier staan.

## Changelog
Nieuwe stack: `AiKoppelingView.vue` toont `GET /api/admin/ai-connector/tools` (Melding: TAK-0002). Migratie 0166 (`suppliers.vat_status|vat_checked_at|vat_name`) en `POST /api/suppliers/{id}/vat-check` met dezelfde VIES-controle als bij klanten (Melding: TAK-0024). Het optionele btw-veld in de webshopkassa blijft in de oude webshop (`hub/`) en volgt bij de omzetting daarvan.
