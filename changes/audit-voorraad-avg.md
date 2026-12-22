---
titel: Voorraad en AVG kloppen beter
---

## Nieuws
- [voorraad] Voorraad boeken (meerdere artikelen): wordt een boeking na een time-out opnieuw verstuurd, dan wordt geen artikel twee keer geboekt; de melding noemt wat al geboekt was.
- [werkorders] Materiaal dat na Gereed op een werkorder wordt geboekt, haalt de voorraad niet nog een keer weg.
- [offertes] Een offerteregel met een deelhoeveelheid (bijv. 2,5 m) haalt de voorraad nu wel weg bij het omzetten naar een verkooporder, en de definitieve factuur van een offerte zonder werkorder of order boekt de voorraad af.
- [klanten] Klanten > Gastgegevens (AVG): inzage en wissen voor webshopgasten zonder klantkaart, op e-mailadres. Oude gastbestellingen worden na de bewaartermijn geanonimiseerd (Beheer > Instellingen).

## Changelog
Audit 1.101.2 (Melding: TAK-0331, TAK-0333, TAK-0334).
- F-01: `WorkOrderStock::bookUsage` nets material lines against what Gereed booked (`gereed:<number>`).
- F-04: fractional quote lines keep their article (`fraction_article_id`); `OrderStock::issueFractions` / `returnFractions` book the quantity off at conversion and back at cancel.
- F-07: `QuoteStockOwner`; `InvoiceLifecycle::bookStock` books the final invoice of a quote without work order or live order.
- F-05: `bulk-book` takes a batch key (source `bulk-boeken:<key>`), skips articles already booked under it, answers `booked` and `already_booked`.
- F-06: `GuestDataSource` + `GuestOrderData` + `GuestInvoiceData`, endpoints `customers/guest-privacy-export` and `customers/guest-anonymize`, setting `guestOrderRetentionDays` and the daily retention task.
