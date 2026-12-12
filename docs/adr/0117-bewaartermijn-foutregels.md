# ADR 0117: Bewaartermijn van foutregels

**Status:** geldig · **Besluit van:** de bouwer · **Vult aan:** ADR 0085 (instellingen overnemen), ADR 0116 (bewaking)

## Aanleiding
De oude app had `logErrorRetentionDays` (standaard 30, 1-180): foutregels in het applicatielogboek (`app_logs`) bleven
langer staan dan de gewone regels (`logRetentionDays`). De nieuwe stack heeft geen eigen applicatielogboek met foutregels.

## Besluit
- De instelling bestaat hier met dezelfde naam, standaard en grenzen (`SettingsRegistry`, Beheer > Instellingen >
  Bewaartermijnen, "Foutregels (dagen)") en komt via `LegacySettingsMap::SAME_KEY` mee bij de overname.
- Ze geldt voor de foutregels die de nieuwe stack wél bewaart: mislukte achtergrondtaken (`failed_jobs`, met de foutmelding)
  en opgeloste incidenten van de bewaking (`monitor_incidents`). Open incidenten blijven altijd staan.
- `ErrorRetention::prune()` ruimt dagelijks om 03:55 (Europe/Amsterdam) op via de scheduler.

## Gevolgen
- Komt er later een centraal logboek met foutregels, dan valt het onder dezelfde instelling.
- `failed_jobs` heeft geen `tenant_id` (tabel van het framework); er is één organisatie (ADR 0011).
