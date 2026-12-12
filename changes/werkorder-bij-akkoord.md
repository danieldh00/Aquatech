---
titel: Werkorder vanzelf klaar bij akkoord
---

## Nieuws
- [werkorders] Zodra een offerte akkoord is, staat er vanzelf een werkorder klaar om in te plannen. Uit te zetten bij Modules (*Werkorder automatisch klaarzetten bij akkoord*).

## Changelog
Nieuwe stack: luisteraar `WorkOrderOnAcceptance` op `QuoteAccepted` maakt één werkorder per geaccepteerde offerte (open, niet ingepland, eigenaar van de offerte), nooit een tweede; module `werkorder-automatisch` (ADR 0080).
