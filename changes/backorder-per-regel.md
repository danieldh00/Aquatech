---
titel: Per orderregel een deel of alles in backorder zetten
---

## Nieuws
- [beheer] In een geopende bestelling kies je per regel hoeveel er nu meegaat. Wat minder is dan besteld gaat in backorder, met een reden: onvoldoende voorraad of voorraad klopte niet. Bij "voorraad klopte niet" vul je het werkelijke aantal in en wordt de voorraad gecorrigeerd en gelogd.
- [beheer] Een nalevering krijgt een eigen pakbon "Nalevering bij bestelling ..." met alleen de regels van die zending, en een backorder-historie per bestelling.
- [voorraad] Openstaande backorders komen bovenop het bestelvoorstel, met het ordernummer erbij.

## Changelog
- Webshopbestellingen: `ship` accepteert `reasons` (`voorraad_klopte_niet` met `actualStock` = voorraadcorrectie vóór de zending in dezelfde transactie, of `onvoldoende_voorraad`); `data.backorderLog` en `backorderLog` in de bestelling; orderdetail met kolom Te leveren nu en redenkeuze.
- Pakbon per zending via `POST /api/admin/web-orders/:id/packing-slip` met `shipmentId`; tweede en volgende zending heet Nalevering en toont alleen de regels van de zending.
- Bestelvoorstel: `webOrders.backorderDemand` (alleen lezen) en `reorderProposal({ backorders })`; kolom Backorder in tabel en Excel, per regel bij de automatische voorstellen. Geen migratie.
