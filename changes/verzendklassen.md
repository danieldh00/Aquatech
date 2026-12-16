---
titel: Verzendklassen voor de webshop
---

## Nieuws
- [beheer] Nieuw in Beheer > Webshop > Verzenden: Verzendklassen. Per klasse een tarief en per klanttype (particulier, zakelijk, groothandel) een bedrag vanaf wanneer verzenden gratis is (leeg = nooit gratis), Alleen afhalen en de regel voor de Waddeneilanden (normaal, toeslag of niet mogelijk). Slepen bepaalt de volgorde: de klasse die het hoogst staat, telt in een winkelwagen. Eronder staan de postcodes van de Waddeneilanden en de standaard verzendklasse per categorie. Je begint met een startset (Doos/rol, Losse bulk, Europallet, Blokpallet, Lengtetransport, Alleen afhalen) met voorbeeldbedragen; pas die aan.
- [voorraad] Op een artikel staat het blok Verzending (webshop): kies de verzendklasse (standaard volgt het de categorie, met erbij welke klasse nu geldt), optioneel een andere klasse vanaf een aantal, en per verpakking een eigen klasse. De webshop, offertes en bestellingen gaan de klassen gebruiken in een volgende versie.

## Changelog
- Nieuw: verzendklassen (`Webshop\ShippingClasses\*`, ADR 0152): tabel `shipping_classes` (migratie 0493) en kolommen `articles.shipping_class_id|shipping_switch_qty|shipping_switch_class_id|shipping_packaging_classes`, `item_categories.shipping_class_id` (migratie 0494). Routes `GET|PUT /api/webshop/shipping-classes` (recht `beheer`, audit `webshop.shipping_classes_updated`) en `GET|PUT /api/articles/{id}/shipping-class` (recht `voorraad`, audit `articles.shipping_class_updated`). Instellingen `shippingIslands` en `shippingClassesSeeded` (intern). Rekenkern `ClassResolver` (klasse per regel: zwaarste van verpakking, artikel en aantalgrens; artikel volgt artikelgroep en categorieketen) en `ClassShipping` (zwaarste klasse één keer, drempel per klanttype, alleen afhalen, Waddeneilanden). Schermen: kaart `ShippingClassesCard.vue` op Verzenden, kaart `ArticleShippingClass.vue` op het artikel. Melding: TAK-0080 (deel 1).
