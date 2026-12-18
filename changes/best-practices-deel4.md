---
titel: Offerte- en werkorderscherm opgeschoond, geen zichtbare verandering
---

## Changelog
Opruiming zonder gedragsverandering (TAK-0193 deel 4):
- `OfferteView` (2150 -> 489 regels) en `WerkorderView` (2130 -> 424): de logica staat in `useQuoteEditor` / `useWorkOrderEditor` (provide/inject), grote blokken zijn eigen componenten (`Quote*Card`, `QuoteDialogs`, `WorkOrder*Card`, `WorkOrderDialogs`). De gerenderde DOM is voor en na vergeleken en gelijk.
- 16 controllers valideren via een FormRequest (baseline inline-validatie 22 -> 6; over zijn alleen de HTML-formulieren van de winkel).
- `ShopContentController` geeft de gevalideerde invoer door in plaats van `$request->all()`; elke `DB::table()` zonder `tenant_id` heeft nu een reden of een filter (`CustomerOrderChanges` filtert op `tenant_id`). Beide baselines leeg.
- Offertes, werkorders en planning breken hun GET-verzoeken af bij verlaten van het scherm (`signal` op 7 fetch-functies).
