# ADR 0023: Leveranciers en artikelen in de nieuwe stack

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0010, 0016 en 0017

## Besluit
- **Twee domeinen.** `Suppliers` (tabellen `suppliers`, `supplier_contacts`, blok 0140) en `Articles` (blok 0160: `articles`, `item_categories`, `main_groups` = merken, `sub_groups` = soorten, `item_units`, `price_settings`, `article_aliases`, `article_suppliers`, `article_packagings`). Articles leest leveranciers alleen via `SupplierDirectory`; er is geen query van het ene domein in de tabellen van het andere.
- **Tabel `articles` zonder voorraad.** De oude `stock_items` had stand, minimum en locatie. Die horen bij het domein Voorraad (blok 0230), dat ze als eigen kolommen of tabel toevoegt. `stock_managed` staat al op het artikel.
- **Artikelgroep met subartikelen** zoals in de oude app (besluit 2026-11-26): `is_group` + `group_id` + `sub_values`. De opties van een groep heten in de database `options` (de naam `attributes` botst met Eloquent). Een groep heeft geen eigen prijs, voorraad of leveranciers; eenheid, btw, omzetgroep, categorie en archiveren gaan mee naar de subartikelen.
- **Sprekende codes** `MERK.SOORT.DIAMETER.DRAADMAAT` (`ArticleCode`, omzetting van `shared/article-code.js`). Met een soort bouwt de server de code; zonder soort is het een vrije code. Een code verandert na het aanmaken nooit meer, ook niet als de soort ontbreekt (strenger dan de oude app). Merk- en soortcodes zijn ook vast. Oude nummers en EAN's van leveranciers staan in `article_aliases` (uniek per organisatie, ook niet gelijk aan een artikelcode).
- **Prijsfactor** (rangorde artikel > voorkeursleverancier > diepste categorie > standaard, dan afronding): de factor per categorie staat op `item_categories.price_factor`, per leverancier op `suppliers.price_factor`, standaard en afronding in `price_settings`. Alleen het scherm Prijsfactor wijzigt ze (recht `beheer`); de verkoopprijs volgt meteen en zonder goedkeuring (`PriceFactors::reprice`, auditregel per gewijzigde prijs). Een gearchiveerde leverancier houdt zijn factor.
- **Categorieën** hebben drie niveaus; een artikel hangt aan niveau 2 of 3.
- **Eenheden** zijn een beheerbare lijst; het artikel bewaart de naam (zoals de oude app), dus een eenheid in gebruik kan niet weg.
- **Verwijderen** kan alleen als niets het artikel of de leverancier gebruikt (foreign key); anders archiveren.
- **Schermpaden:** `/app/artikelen/overzicht`, `/app/artikelen/artikel/:id`, `/app/artikelen/indeling`, `/app/artikelen/prijsfactor` en `/app/leveranciers`. `/app/artikelen/` zelf blijft bij de oude app, omdat daar voorraad, inkoop en telling nog onder hangen.
- **Artikelenlijst** (wens eigenaar 2026-12-12): alleen zoeken, categorie, leverancier en één keuzelijst *Toon* (alle actieve, zonder categorie, inclusief gearchiveerd, alleen gearchiveerd). Geen losse vinkjes en geen import- of exportknoppen op deze pagina: die komen op een aparte pagina Import/export.

## Reden
Artikelen, webshop en inkoop gaan voor (eigenaar 2026-12-12). Door voorraad los te houden kunnen Voorraad, Inkoop en Telling als aparte threads bouwen zonder in dezelfde tabellen te schrijven.

## Gevolg
- Nog `open` in de omzetlijst: de voorraadlijst zelf (`GET /api/stock`), de omzetting van bestaande codes, samenvoegen tot een artikelgroep, kortingsregels en prijslijsten van leveranciers, btw-controle van leveranciers, etiketten en de AI-rondes (laat, ADR 0017).
- *Toon*-keuzes op voorraad (met voorraad, onder minimum) en concepten volgen met het domein Voorraad.
- Afbeeldingen en PDF's (ADR 0041), de pagina Import en export en de import uit de oude database (ADR 0042) zijn gebouwd.
- De gegevens uit de oude database komen met de cutover over.
- De omgezette bestanden staan bevroren in `hub/` (`docs/omzetting/bevroren.json`).
