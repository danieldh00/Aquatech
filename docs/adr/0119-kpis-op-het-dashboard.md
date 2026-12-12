# ADR 0119: KPI's op het dashboard van beheerders

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018; gedrag van de oude app, `kpi-catalog.js`), 2026-12-12 · **Vult aan:** ADR 0085 (instellingen overnemen), ADR 0016 (bedragen in centen)

## Besluit
- **Een domein `Dashboard`** met een vaste catalogus van elf KPI's (`KpiCatalog`): openstaand bedrag, vervallen facturen, gefactureerd (omzet excl. btw), open offertes, geaccepteerde offertes, open werkorders, te verzenden webshopbestellingen, webshop-omzet, onder minimumvoorraad, inkooporders onderweg en bezetting van de week. Alle bronnen bestaan in de nieuwe stack, dus geen KPI is weggelaten. Elke KPI heeft zijn module en zijn recht; een nieuwe KPI is één regel in de catalogus en één tak in `KpiValues`.
- **Wat iemand ziet** (`GET /api/kpis`, recht `beheer`): alleen KPI's die in de instelling aan staan, waarvan de module aan staat en waarvoor de gebruiker het recht van die module heeft, in de volgorde van de instelling. Staat de module `dashboard-cijfers` uit, dan is de lijst leeg (de server beslist, het scherm verbergt alleen). De webshop-KPI's volgen de module `webshop` (in de oude app `webshop-bestellingen`).
- **Berekening**: één query per KPI, altijd gefilterd op `tenant_id`, bedragen in hele centen (de oude app rekende in euro's). De periode (week, maand, laatste 30 dagen, jaar) telt in dagen van Europe/Amsterdam; momenten (akkoord, webshopbestelling) lopen van het begin van de eerste tot het begin van de dag na de laatste dag. *Gefactureerd* telt `excl_cents` (na korting, credits afgetrokken), *Openstaand bedrag* telt creditfacturen mee zoals de oude app. De indexen `(tenant_id, status, due_date)`, `(tenant_id, invoice_date)`, `(tenant_id, status)` en `(tenant_id, status, created_at)` bestonden al; er is geen migratie.
- **Keuze in Beheer** (Beheer > KPI's op het dashboard, `GET|PUT /api/admin/dashboard-kpis`): aan/uit, volgorde en periode in de interne instelling `dashboardKpis`. Een onbekende of dubbele sleutel valt weg, een ontbrekende KPI komt achteraan met zijn standaardstand (standaard aan: openstaand, vervallen, gefactureerd, open offertes; periode maand). Audit `dashboard_kpis.updated`.
- **Overname**: de oude instelling `dashboardKpis` gaat mee met `instellingen:import-oud` (status `overgenomen`); een KPI die hier niet bestaat valt weg.
- **Scherm**: het blok *KPI's* op het startscherm (`HomeView`) in een eigen chunk (`KpiBlok.vue`), geladen alleen voor wie `beheer` heeft en de module aan heeft; het keuzescherm is een eigen Beheer-pagina in plaats van een kaart in Modules.

## Gevolg
- Een nieuwe module met een kengetal voegt een KPI toe in de catalogus; hij verschijnt vanzelf achteraan in Beheer.
