---
titel: Volgcode meegeven bij handmatig verzenden
---

## Nieuws
- [beheer] Bij het verzenden van een bestelling in Beheer kun je een volgcode invullen voor een pakket dat niet via een DPD-label gaat. De klant krijgt de code in de verzendmail.

## Changelog
TAK-0056: `POST /api/orderpick/orders/{order}/pick` accepteert optioneel `tracking_code`, die op de zending wordt gezet. De verzendmail toont een volgcode voor elke vervoerder (zonder link buiten DPD). Het bestaande verzenden per regel, de volgcode achteraf en de annulering blijven; geen vrije statuswijziging (voorraad en reserveringen blijven zo kloppen).
