# Stand 2026-12-12: KPI's op het dashboard en meetcorpus (restschermen D)

## Wat er staat
- KPI's op het dashboard (ADR 0119): `GET /api/kpis` (alleen beheerders, module *dashboard-cijfers*), per tegel alleen wat de rol en de modulestand toestaan, bedragen in centen. 11 KPI's: openstaand, vervallen, omzet, offertes, offertes akkoord, werkorders open, webshop nieuw, webshop omzet, voorraad onder minimum, inkooporders open, bezetting. Alle bronnen bestaan in de nieuwe stack, dus er is geen KPI weggelaten.
- Keuze van KPI's, volgorde en periode (week, maand, 30 dagen, jaar) onder Beheer > KPI's op het dashboard (aparte pagina, geen kaart in Modules): `GET|PUT /api/admin/dashboard-kpis`, audit `dashboard_kpis.updated`. Het dashboard laadt het blok als eigen chunk (`KpiBlok.vue`).
- Meetcorpus (ADR 0118): schakelaar `planCorpus` onder Beheer > Instellingen > AI (standaard uit). `POST /api/plan/corpus` bewaart de tekening versleuteld (migratie 0575, kolommen op `plan_recognitions`) met het gecorrigeerde eindplan; 409 `disabled` als de schakelaar uit staat; alleen met recht `plannen.goedkeuren` en op een goedgekeurd plan.
- Overname uit de oude app: `planCorpus` en `dashboardKpis` staan op `overgenomen` in `LegacySettingsMap` (alleen als hier nog niets bewaard is). Oude corpustekeningen komen mee met `planner:import-oud` (opent ze met de oude hoofdsleutel en versleutelt opnieuw).

## Wat volgt
- Niet overgenomen: de exporttools van het corpus (`corpus-export.js`, `recog-bench.js`) en de oude AI-uitkomsten en kleurtellingen in `plan_recognitions`.
- De oude module `webshop-bestellingen` hoort bij `webshop` voor de KPI-modulecontrole.
- `ImageCleaner::clean` heeft optionele limietparameters gekregen (domein Artikelen, standaardwaarden ongewijzigd).

## Handwerk voor de eigenaar
- Zet je het corpus aan: neem het bewaren van tekeningen op in de privacyverklaring en het verwerkingsregister.
- Voor de oude corpustekeningen is `LEGACY_MASTER_KEY_FILE` (of `--sleutelbestand`) nodig bij `planner:import-oud`.
