---
titel: Oude webshop gebruikt het geheugen van de grotere server
---

## Changelog
WordPress-shop: de database houdt vanaf 8 GB 512 MB aan tabellen in het geheugen (was 128 MB) en mag 1024 MB gebruiken. `0024 --installeren` vervangt de database nu zelf,
achter de onderhoudspagina van WordPress, en zet hem terug als hij niet start. `0024 --diagnose` toont het geheugen van alle containers en de grootte van de database. Melding: TAK-0636.
