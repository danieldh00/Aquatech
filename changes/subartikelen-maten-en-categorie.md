---
titel: Subartikelen en webshopcategorie
---

## Nieuws
- [voorraad] Een artikel openen werkt weer volledig: de artikelgroep toont zijn subartikelen (klein naar groot) en je kunt er met één veld een subartikel bijzetten.
- [voorraad] Maten van subartikelen staan met een ×-teken ertussen, bijvoorbeeld 50 × 25 × 50 mm, en de naam van de artikelgroep houdt geen losse "x x" meer over. Bestaande namen en maten zijn aangepast; artikelcodes blijven gelijk.
- [voorraad] Bij een nieuw artikel kies je de webshopcategorie (met een voorstel uit de naam). Zonder categorie kwam een artikel onder Overig in de webshop.

## Changelog
- Fout hersteld: `renderItem` in `artikelen.js` zocht `#d-articleGroup-note`, terwijl `index.html` `d-parent-note` had (restant van de hernoeming naar artikelgroep). Daardoor stopte het tekenen van elk artikel vóór het blok Subartikelen. Id aangepast; `test/artikelen-element-ids.test.js` bewaakt alle `$('#id')`-zoekacties van Artikelen.
- `splitName` (samenvoegen) rekent een losse x of × tussen twee maten tot de maat (`formatMeasure`: "50 × 25 × 50 mm"); migratie 111 herstelt bestaande waarden (`sub_values`, `attributes`), de naam van subartikelen en losse "x x" in namen. Codes blijven ongewijzigd.
- Migratie 112: `stock_items.shop_categories` (JSON-lijst met namen uit het menu). Een gekoppeld webshopproduct met categorieën gaat voor (`storefront-data.js`, `price-factor.js`). `GET /api/stock/shop-categories?name=` geeft het menu en een voorstel (`artikelen/shop-category.js`); `POST|PUT /api/stock/items` nemen `shopCategory` aan en weigeren een naam die niet in het menu staat.
- Artikelgroep: veld *Subartikel toevoegen* (een waarde per kenmerk) boven de tabel; de lijst staat klein naar groot.
- Nieuw artikel: webshopcategorie verplicht zodra het geen concept is, voorgevuld uit de naam.
