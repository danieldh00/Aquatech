# Status 2026-12-13: module switches and route rights

## Done
- Module switches enforced on the server (ADR 0143): voorraad, voorraadtelling, inkoop-inlezen, plan-herkennen-ai,
  planning, afspraaklink, webshop (+ bestellen, gast, voorraadmelding), nieuws, dashboard-cijfers.
- Background: stock alerts and hourly automatic purchase proposals follow their switch; the automatic deposit invoice
  follows `aanbetaling-automatisch`.
- Sidebar and route guard follow the module of the screen.
- `RouteRightsTest` guards that every signed-in route checks a right (12 routes allowed with a reason).

## Next
- GDPR retention jobs (ipRetentionDays, auditRetentionDays, AI usage, tokens).
- Switches without effect: see ADR 0143.
