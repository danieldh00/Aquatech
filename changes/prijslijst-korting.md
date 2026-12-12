---
titel: Prijslijst van de leverancier inlezen met korting en ingangsdatum
bump: minor
---

## Nieuws
- [voorraad] Bij Leveranciers vind je de knop *Prijslijst importeren*: kies een Excel-bestand, wijs de kolommen aan (de keuze wordt onthouden), vul de ingangsdatum in en controleer wat er verandert vóór je iets doorvoert. De inkoopprijs is bruto min de inkoopkorting; de verkoopprijs volgt via de prijsfactor.
- [voorraad] Een leverancier heeft nu een standaard inkoopkorting met een notitie, en uitzonderingen per categorie of per artikel.
- [voorraad] Het controleoverzicht toont per regel de oude en nieuwe inkoop- en verkoopprijs, apart de artikelen die met de hand zijn aangepast sinds de vorige import, onbekende codes (overslaan, koppelen of nieuw artikel, nooit automatisch) en vervallen artikelen (optioneel archiveren).

## Changelog
TAK-0015, bouwt voort op de prijslijstimport (V-30). Migratie 122: `suppliers.default_discount_pct`, `discount_note`, `price_list_mapping`; `item_suppliers.gross_price`, `discount_pct`, `price_list_at`; tabellen `supplier_discount_rules` (uitzondering per categorie of artikel), `supplier_price_lists` (historie) en `supplier_price_changes` (klaargezette prijzen).
- `supplier-price-list.js`: brutoprijs of nettoprijs, korting artikel > categorie > leverancier, ingangsdatum (vandaag of eerder = meteen, later = klaargezet en uurlijks doorgevoerd via `app.locals.supplierPricesDueAll`), handmatig aangepast, onbekende regels met voorstel op omschrijving (`links`, `creates`), vervallen artikelen (`archive`), uitgevinkte regels (`exclude`) en kolomkeuze (`mapping`, `mode: 'columns'`).
- Routes `GET|PUT /api/suppliers/:id/discount-rules` en `GET /api/suppliers/:id/price-lists`.
- Frontend `artikelen/price-list.js` en het blok *Inkoopkorting en prijslijst* in het leveranciersformulier.
