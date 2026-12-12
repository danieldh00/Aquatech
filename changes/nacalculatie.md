---
titel: Nacalculatie per werkorder
---

## Nieuws
- [nacalculatie] Op elke werkorder zie je nu de nacalculatie: begroot tegen werkelijk (uren, materiaal, korting), de kosten, de opbrengst en de marge, ook als Excel.
- [werkorders] Uren en materiaal die offline geboekt zijn, gaan bij een tijdelijke drukte op de server later vanzelf opnieuw mee.

## Changelog
- Nieuwe stack: `WorkOrderCosting`, `GET /api/workorders/{id}/costing` en `…/costing.xlsx` (rechten `werkorders` + `nacalculatie`, module Nacalculatie, `no-store`), kaart *Nacalculatie* op de werkorder. ADR 0084.
- Werkorderfactuur: uurtarief uit Offertes > Instellingen (`quoting.hourly_rate_cents`); niet ingevuld blijft € 0 met waarschuwing.
- Offline wachtrij: een boeking die de server tijdelijk weigert omdat er te veel tegelijk binnenkomt (429) gaat later opnieuw; de offline kopie van werkorders wordt ook gewist als de sessie verloopt.
