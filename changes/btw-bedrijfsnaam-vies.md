---
titel: Bedrijfsnaam ophalen bij het btw-nummer
---

## Nieuws
- [klanten] Vul je bij een zakelijke klant een btw-nummer in, dan controleert het systeem het nummer bij VIES en vult de bedrijfsnaam automatisch in als die nog leeg is. Staat er al een andere naam, dan zie je de naam van VIES en kies je zelf of je die overneemt.
- Een klant die in de webshop een zakelijk account aanvraagt krijgt de naam van VIES voor als die afwijkt van wat is ingevuld, en kiest zelf welke naam gebruikt wordt.

## Changelog
- `GET /api/customers/vat-lookup?vatNumber=` (recht `klanten`, limiet `vies-klant`) geeft status en bedrijfsnaam uit `vies.check`; het klantformulier en de klantkaart (`wireVatLookup` in `klanten.js`) vullen een lege bedrijfsnaam of bieden *Voorgestelde bedrijfsnaam gebruiken* aan.
- Webshop `POST /account/zakelijk/`: bij een geldig btw-nummer met een afwijkende naam komt eerst een keuze (`viesChoice` `vies`|`keep`); er wordt niets stil overschreven. Limiet `vies-winkel` per bezoeker. Het adres komt niet mee: dat blijft de PDOK-controle.
