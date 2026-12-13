# ADR 0128: Klantorder laten leveren door de leverancier

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-13 · **Vult aan:** ADR 0035 (inkoop), ADR 0046 (webshopbestellingen)

## Context
Melding TAK-0022 (oude app): sommige artikelen levert de leverancier rechtstreeks aan de klant. Bij een webshopbestelling met zo'n artikel moet er een inkooporder bij die leverancier klaarstaan, met het afleveradres van de klant, als PDF te mailen, en de volgcode van de leverancier moet de klant bereiken. De nieuwe stack had dit nog niet.

## Besluit
Zoals in de oude app, binnen het domein Purchasing.
- **Vinkje op het artikel**: `articles.supplier_delivers` (migratie 0170, *Laten leveren door leverancier*), niet op een artikelgroep. `PurchasePrices::supplierDeliversAmong` geeft de artikelen die meedoen.
- **Klaarzetten**: event `WebOrderPlaced` (na de transactie van `OrderPlacer`, niet bij een herhaald verzoek) → listener `PrepareSupplierOrders` (wachtrij) → `CustomerOrderSupply::generate`. Per leverancier (voorkeursleverancier, anders de eerste koppeling) één concept-inkooporder met herkomst `klantorder`, `web_order_id` en het openstaande aantal per regel (`PurchasingOrderSource`, interface `CustomerOrderSource`). Een advisory lock en een unieke index (omgeving, klantorder, leverancier, niet geannuleerd; migratie 0275) houden het bij één. Ophalen = levering in het eigen magazijn. Een artikel zonder leverancier wordt overgeslagen en gemeld. Opnieuw klaarzetten kan vanuit de webshopbestelling (`POST /api/purchasing/customer-orders/generate`); een bestaande order blijft.
- **Afleveradres**: `delivery_kind` klant | magazijn | anders + `delivery_to` (jsonb), alleen te wijzigen zolang de order concept is (`PUT …/orders/{id}/delivery`). Magazijn = adres uit het bedrijfsprofiel.
- **Nooit vanzelf versturen**: `POST …/orders/{id}/send` (limiet 30 per 10 minuten) bestelt een concept voor een klantorder en mailt in één stap (*Goedkeuren en versturen*); een gewone order mailt alleen als hij besteld of deels ontvangen is. Opnieuw versturen vraagt `resend`. Hoogstens drie ontvangers; bcc naar het bedrijfsadres alleen bij een klantorder. De PDF (`PurchaseOrderPdf`, kop en voet via `DocumentFrames`) wordt pas bij het verzenden gemaakt; ook los te downloaden (`GET …/pdf`).
- **Taal**: PDF en mail aan de leverancier in het Nederlands, Engels of Duits (`suppliers.language`, migratie 0141, veld *Taal van de inkooporder* bij de leverancier; vaste teksten, eenheden, bedragen en datums in `PurchaseOrderLanguage`). Leeg = automatisch: Nederlands in Nederland, anders Engels (zoals de standaard in de oude app); een bewust gekozen Nederlands blijft Nederlands (migratie 0142 maakt de kolom leeg-baar en zet de oude standaard `nl` op automatisch). De mail aan de klant (volgcode) blijft Nederlands.
- **Volgcode**: `POST …/orders/{id}/tracking` bewaart de code en mailt de klant één keer per code (de laatst gemailde code staat in `tracking_mailed_code`, migratie 0276, zodat wissen en opnieuw invullen niet opnieuw mailt), alleen als de leverancier bij de klant aflevert.
- **Voorraad**: een order met `web_order_id` die niet in het magazijn aankomt telt niet als onderweg (`PurchaseOrders::incomingUnits`, `ShopIncomingDeliveries::expectedOn`).
- **Overname**: `inkoop:import-oud` neemt `web_order_id`, afleveradres, volgcode en mailstatus mee; een klantorder zonder bestelling wordt `handmatig`. `artikelen:import-oud` neemt het vinkje mee.

## Gevolgen
- Ontvangen van een order die rechtstreeks naar de klant gaat wordt niet geblokkeerd (zoals in de oude app).
- Een bestelling uit een offerte (ADR 0129) zet via hetzelfde event ook leveranciersbestellingen klaar.
- Track & trace uit de mail van de leverancier herkennen en een filter op leverancier ontbreken nog.

## Changelog
- Nieuwe stack, Melding: TAK-0022 (ADR 0128): migraties 0141 (`suppliers.language`), 0170 (`articles.supplier_delivers`) en 0275 (`purchase_orders.web_order_id|delivery_kind|delivery_to|tracking_*|mail_sent_*`, herkomst `klantorder`); event `WebOrderPlaced` + listener `PrepareSupplierOrders`; routes `/api/purchasing/customer-orders[/generate]`, `/api/purchasing/orders/{id}/pdf|mail|send|delivery|tracking`; schermen: vinkje op het artikel, paneel op de inkooporder, blok Leveranciersbestellingen in de webshopbestelling.
