---
titel: AI-koppeling boekt geen dubbele uren meer bij een herhaalde vraag
---

## Changelog
Nieuwe stack, MCP `boek_uren` en `boek_materiaal` (ADR 0080): datum (JJJJ-MM-DD) en tijden (UU:MM) worden gecontroleerd vóór de duplicaatquery (geen 500 meer bij een ongeldige datum); een afgeleide `client_id` per venster van 10 minuten maakt een gelijktijdige of herhaalde aanroep idempotent (niet bij `ookAlsHetDubbelLijkt`).
