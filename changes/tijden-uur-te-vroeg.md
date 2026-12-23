---
titel: Tijden kloppen weer op de minuut
---

## Nieuws
- Een nieuwe order, factuur, notitie of werkorder krijgt weer de juiste tijd. Op de testomgeving stond elke nieuwe tijd een uur te vroeg.

## Changelog
- Every moment goes to PostgreSQL with its own offset (`MomentConnection`, `MomentGrammar`) and the database session runs on UTC. Before, a time without zone was read in the time zone of the database server: one hour (summer: two hours) too early on a server on Europe/Amsterdam, and values in Dutch time were off on a server on UTC. Existing rows are not changed (Melding: TAK-0414).
- The customer notes in the privacy export and the completion day of a work order at a location are shown in Dutch time (Melding: TAK-0414).
