---
titel: Registreren als bestaande klant en automatische verzendklasse
---

## Nieuws
- [beheer] Webshop: registreren met het e-mailadres van een klant die al in de app stond gaf "Server Error". Die klant krijgt nu een mail om zelf een wachtwoord in te stellen; een fout in de webshop toont altijd een Nederlandse melding.
- [beheer] Verzendklassen: per klasse een Max gewicht, Max gordelmaat en Max lengte. Een artikel of verpakking op Automatisch (standaard) krijgt de eerste klasse die past; bij het artikel staat welke klasse nu geldt en waarom. Een gekozen klasse gaat altijd voor. Bedragen tonen "(Ex. BTW)".

## Changelog
- Shop registration: an existing customer without account with the same address gets its own set-password mail (409 `customer_invited`, registrant's input discarded), else 409 `customer_exists`; shop API 500s get a Dutch message (Melding: TAK-0152).
- Shipping classes: migration 0495 (class limits, `articles.shipping_class_auto`), `AutoClass`, reasons per unit on the article card, bulk and Excel value `automatisch` (Melding: TAK-0153).
