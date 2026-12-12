---
titel: Nacalculatie per werkorder
---

## Nieuws
- [nacalculatie] Op elke werkorder zie je nu de nacalculatie: begroot tegen werkelijk (uren, materiaal, korting), de kosten, de opbrengst en de marge, ook als Excel.

## Changelog
- Nieuwe stack: `WorkOrderCosting`, `GET /api/workorders/{id}/costing` en `…/costing.xlsx` (rechten `werkorders` + `nacalculatie`, module Nacalculatie, `no-store`), kaart *Nacalculatie* op de werkorder. ADR 0084.
- Werkorderfactuur: uurtarief uit Offertes > Instellingen (`quoting.hourly_rate_cents`); niet ingevuld blijft € 0 met waarschuwing.
- Reviewpunten PR 707: offline wachtrij probeert een boeking met 429 later opnieuw (niet als geweigerd), offline kopie ook gewist als de sessie elders verliep.
