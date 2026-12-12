# Artikelscherm: blokken en categorie aanmaken (2026-12-12)

## Wat
- `UiCard` klapt in en uit wanneer het scherm `COLLAPSIBLE_CARDS` levert (`components/ui/collapsible-cards.ts`); alleen het artikelscherm doet dat. Inhoud blijft gemonteerd (formulierstand blijft). Na een mislukte opslag gaan alle blokken open (`openAllToken`).
- Blok Afbeelding en PDF's staat bovenaan.
- `CategoryQuickAdd` (artikelscherm en venster Nieuw artikel): maakt hoofd-, tweede en optioneel derde categorie aan en kiest die.

## Volgt
Zie de rest van de meldingencontrole (bulk, inkoop, backorder). Geen migratie, geen handwerk.
