# Factuur online betalen en betalingsherinneringen (2026-12-12)

## Wat
- ADR 0053, migraties 0412 (`invoice_payments`) en 0413 (`invoice_reminders`).
- Betaallink in de factuurmail, webhook, portaal-API voor betalen; herinneringen elk uur via de scheduler.
- `factuurbetalingen:import-oud --auto` in de eerste-start-keten (`Takeover::STEPS`, `entrypoint.sh`).
- SPA: Facturen > Instellingen kaart Betalingsherinneringen; factuur toont online betalingen en herinneringen.

## Volgt
- Betaalknop in het portaalscherm `/app/portaal`, meldingen met foto's, installatiedossier per locatie, seizoensherinneringen (vervolg-PR).

## Handwerk voor de eigenaar
Geen.
