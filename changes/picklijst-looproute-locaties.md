---
titel: Pickinglijst in looproute-volgorde met locaties per verpakking
---

## Nieuws
- [beheer] Nieuw scherm Beheer > Locaties: maak magazijnlocaties aan (bijvoorbeeld 40C-1, 20C-1) en zet ze met slepen in de volgorde van de looproute.
- [voorraad] Op het artikelscherm kies je de locatie per artikel en eventueel een andere locatie per verpakking. Een doos kan dus in container 20C liggen terwijl de losse stuks in 40C liggen.
- De pickinglijst (app en afdruk) loopt langs de looproute en toont de locatie van de bestelde verpakking. Regels zonder locatie staan onderaan, per hoofdcategorie en artikelcode.
- Op het bestelscherm staat een label "In picking" of "Gepickt" zodra het picken is gestart of klaar is.

## Changelog
Melding: TAK-0049 en TAK-0042 (restpunten). Migratie 0635: `stock_locations` (code uniek per organisatie, `position`) en `article_packagings.location`. `WarehouseLocations` (lijst, toevoegen, hernoemen verplaatst artikelen en verpakkingen mee, verwijderen alleen als ongebruikt, herordenen), routes `/api/stock/locations` (lezen `voorraad`, wijzigen `beheer`), poortmethode `ShipmentStock::routeOrder`, `ArticleDirectory::mainCategoryNames`. `Picking::detail` sorteert gereed eerst, dan op looproute (code buiten de route daarna natuurlijk), zonder locatie onderaan op hoofdcategorie en code; de verpakkingslocatie gaat voor de artikellocatie. Bestelscherm: `picking` in `GET /api/webshop/orders/{order}` en pil. Review-restpunten GO!: `goOf` rekent beschikbaarheid één keer, extra tests voor 404 andere organisatie en onvolledig adres.
