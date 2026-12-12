# Webshop: oude bestellingen overnemen (2026-12-12)

## Wat
- `php artisan webshop:import-oud [--dry-run] [--auto] [--organisatie=]`: `web_orders` (JSON in `data`) van de oude app naar `web_orders`, `web_order_lines` en `web_order_payments` in centen (`LegacyOrderImporter`).
- Idempotent op id; een tweede run koppelt ontbrekende klanten en artikelen. Nummerbotsing, onleesbare data, regels zonder aantal en gebroken aantallen worden geteld in het rapport.
- `--auto` in de entrypoint van de migrate-container, na `mail:import-oud --auto`; wacht op klanten en artikelen en draait één keer (instelling `webshopImport`).
- `CustomerDirectory::known()/any()` en `ArticleDirectory::any()` zijn nieuw (alleen lezen).

## Keuzes van de bouwer
In ADR 0049. Geen migratie nodig (geen hulptabel). Niet overgenomen: historie, zendingen, retouren, dropshippingpakbon, wholesale-markering.

## Open
- `klanten:import-oud` en `artikelen:import-oud` hebben nog geen `--auto`; tot dan loopt deze stap pas als hun gegevens er op een andere manier zijn.

## Handwerk voor de eigenaar
Geen; bij de cutover loopt het vanzelf (`docs/omzetting/cutover.md`).
