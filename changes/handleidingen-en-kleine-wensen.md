---
titel: Kleine verbeteringen in artikelen, bestellingen en de webshop
---

## Nieuws
- [artikelen.inzien] De knoppen "+ Artikel" en "Import / export" zie je alleen nog als je ze mag gebruiken.
- [verkooporders.inzien] Na het annuleren van een bestelling verdwijnt het blok Zendingen meteen.
- [offertes.inzien] Staat er bij de verwachte uren van een post iets wat geen getal is, dan zegt de offerte niet meer "Opgeslagen".
- [inkoop.inzien] Een prijslijst met alleen de huidige prijs kun je opslaan als er nog een nieuwe prijs klaarstond. Die klaarstaande prijs vervalt dan.
- [webshop.inzien] Webshop: bij het afrekenen is het adres van de klant al ingevuld, Mijn account noemt het e-mailadres één keer en de tabel Levering past in haar vak.

## Changelog
- Handleidingen: a guide per new feature with its modules, rights and settings, on the test environment only (`GET /api/guides`, `/app/handleidingen`, button in the top bar) (Melding: TAK-0401).
- Test data: articles have the unit `st` from the unit list, so they can be saved; existing test articles are repaired (Melding: TAK-0415).
- Articles list: "+ Artikel" needs `artikelen.bewerken`, "Import / export" needs `artikelen.importexport` (Melding: TAK-0419).
- Order page reloads the shipments after a cancel; checkout starts with a complete Dutch address of the customer card; quote header with an unreadable number (Melding: TAK-0425).
- Price list import: rows that withdraw a waiting price (`drops_waiting`) can be saved without another change (Melding: TAK-0388).
