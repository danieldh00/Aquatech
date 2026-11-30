---
titel: Auditlog bij artikelwijzigingen en kortere voorraadreservering
---

## Nieuws
- Wijzigingen aan een artikel (prijs, code, naam, btw, archief) staan nu in het auditlog.
- Een onbetaalde online bestelling houdt de voorraad nog maar beperkt vast als de betaalpagina steeds opnieuw wordt geopend.

## Changelog
- BV-05: `PUT /api/stock/items/:id` schrijft audit `voorraad_artikel_gewijzigd` met oud en nieuw per gewijzigd veld.
- BV-08: `purgeStaleDrawings` wist ook de concept-offerte van het gastaccount van een niet-behandelde openbare tekening.
- BV-16: `holdForPayment` verlengt de voorraadreservering hoogstens twee keer (`data.holdRenewals`); daarna geen nieuwe reservering meer voor een vrijgegeven bestelling.
