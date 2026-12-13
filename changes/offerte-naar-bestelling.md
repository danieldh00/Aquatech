---
titel: Offerte omzetten naar bestelling
---

## Nieuws
- [voorraad] Bij een leverancier kies je voor de inkooporder nu ook *Automatisch*: Nederlands in Nederland, anders Engels. Kies je Nederlands, dan blijft het Nederlands.
- [beheer] Een geaccordeerde offerte zet je met één knop om naar een bestelling op rekening, met dezelfde regels en bedragen. Voorraad die er is wordt gereserveerd, de rest wacht op levering. Levert de leverancier een artikel rechtstreeks, dan staat ook die inkooporder klaar.

## Changelog
- Leveranciers: taal van de inkooporder kan op *Automatisch* (Nederlands in Nederland, anders Engels); Nederlands blijft Nederlands (migratie 0142). Een volgcode die al gemaild is gaat na wissen en opnieuw invullen niet nog eens naar de klant (migratie 0276).
- Nieuwe stack (ADR 0129): offerte → webshopbestelling (`GET|POST /api/quotes/{id}/order`), migratie 0487 `web_orders.quote_id`; geweigerd naast een werkorder of factuur.
