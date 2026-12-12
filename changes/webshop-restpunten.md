---
titel: Webshop: geen dubbele bestelling na een time-out
---

## Nieuws

## Changelog
- Webshop in API-stand: het afrekenformulier stuurt een sleutel per poging mee (`Idempotency-Key`, ADR 0080); na een time-out of een tweede klik komt er geen tweede bestelling.
- Webshop in API-stand: de bestelhistorie haalt alleen de getoonde pagina op bij de API.
