---
titel: Een wachtende pick wordt nooit dubbel geboekt
---

## Nieuws
- [orderpick] Een pick die zonder verbinding wacht en daarna opnieuw wordt verstuurd, boekt de voorraad niet twee keer af.
- [orderpick] Picken toont één open regel met grote knoppen en daaronder alle regels compact, zoals in de oude app.

## Changelog
`POST /api/orderpick/orders/{order}/pick` neemt een optionele `client_id` (uuid, migratie 0527, uniek per order). Dezelfde sleutel nogmaals geeft de eerste zending terug zonder boeking; de SPA stuurt de sleutel mee bij direct versturen en bij de offline wachtrij. Raakt ADR 0142 (geen sleutel op een wachtende pick).
Pickscherm: één open regel als kaart (locatie, scanstatus, aantal met − en +, OK, Niet aanwezig, bevestigen zonder scan) met daaronder de compacte regelrijen van de oude app; scannen opent de passende regel, OK mag pas na scan.
