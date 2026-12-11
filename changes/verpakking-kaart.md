---
titel: Verpakking kiezen op de productkaart, met prijs per stuk en voordeel
---

## Nieuws
- [voorraad] De code van een verpakking mag nu net zo lang zijn als een artikelcode (bijvoorbeeld ATN.PF230V13A-D12).
- In de winkel kies je op de productkaart (categorie en zoekresultaten) direct een verpakking, zoals doos of pallet. De prijs wordt de totaalprijs van de verpakking, met eronder de prijs per stuk en het voordeel. Je ziet alleen verpakkingen die voor jouw klantgroep zijn bedoeld.

## Changelog
TAK-0010 deel 1. Verpakkingscode tot 40 tekens (letters, cijfers en - . / +; `@` blijft verboden). Productkaarten in categorie- en zoeklijsten krijgen een keuzelijst Verpakking (`packagingsForMany` in storefront.js: één prijsberekening per pagina via `priceCart`, alleen actieve verpakkingen die voor de klantgroep zichtbaar zijn); `storefront-sub-items.js` past prijs, voorraadlabel en winkelwagencode direct aan. `webshop/pack-price.js` rekent prijs per stuk, percentage en voordeel; de regel staat ook op de productpagina na het kiezen. Geen migratie.
