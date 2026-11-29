---
titel: Prullenbak voor verwijderde werkorders
---

## Nieuws
- Een verwijderde werkorder staat in de Prullenbak (knop op het werkorderoverzicht, voor planner en beheerder) en is daar terug te zetten, met zijn voorraadreservering. [planning]

## Changelog
- `GET /api/workorders-deleted` en `POST /api/workorders/:id/restore` (recht `planning`, audit `werkorder_hersteld`); terugzetten weigert met 409 `has_work_order` als er intussen een andere werkorder aan dezelfde offerte hangt.
