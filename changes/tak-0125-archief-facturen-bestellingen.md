---
titel: Facturen en webshopbestellingen in het archief
---

## Nieuws
- [beheer] Beheer > Archief kent nu ook facturen en webshopbestellingen: afgeronde stukken kun je archiveren en terughalen. Gearchiveerde stukken staan niet meer in de lijsten. Facturen en bestellingen worden hier niet definitief verwijderd.

## Changelog
Migration 0620 `archived_at` on invoices and web_orders; kinds `facturen` and `webshopbestellingen` in ArchiveKind (no purge); invoice and order lists skip archived rows; the legacy importers keep `archived_at`. Melding: TAK-0125.
