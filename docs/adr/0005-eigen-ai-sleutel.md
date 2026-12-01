# ADR 0005: Elke tenant een eigen AI-sleutel

**Status:** geldig · **Besluit van:** Daniël, projectstart

## Besluit
Elke organisatie gebruikt een eigen AI-API-sleutel (Beheer > Instellingen). Nooit een Claude-abonnement of setup-token voor AI-functies in de app.

## Reden
Kosten en voorwaarden (ToS) horen bij de tenant; de Claude-reviews in CI zijn de enige uitzondering.

## Gevolg
Dagplafonds per tenant (`aiDailyLimit`). Op termijn moeten plannen ook zonder AI te genereren zijn.
