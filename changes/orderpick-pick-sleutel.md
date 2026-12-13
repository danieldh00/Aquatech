---
titel: Een wachtende pick wordt nooit dubbel geboekt
---

## Nieuws
- [orderpick] Een pick die zonder verbinding wacht en daarna opnieuw wordt verstuurd, boekt de voorraad niet twee keer af.

## Changelog
`POST /api/orderpick/orders/{order}/pick` neemt een optionele `client_id` (uuid, migratie 0522, uniek per order). Dezelfde sleutel nogmaals geeft de eerste zending terug zonder boeking; de SPA stuurt de sleutel mee bij direct versturen en bij de offline wachtrij. Raakt ADR 0142 (geen sleutel op een wachtende pick).
