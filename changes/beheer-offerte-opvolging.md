---
titel: Offerte-opvolging in Beheer
---

## Nieuws
- [beheer] Beheer > Instellingen > Offerte-opvolging: een gemailde offerte zonder reactie krijgt na het gekozen aantal dagen automatisch een vriendelijke herinnering met de link naar de offerte.

## Changelog
Offerte-opvolging (nieuwe app, ADR 0133): migratie 0603 (`quotes.followup_count`, `followup_at`), uurlijkse ronde `QuoteFollowUps`, instelling via `GET|PUT /api/admin/quote-follow-up` (recht `beheer`, module Automatische opvolging) en scherm Beheer > Instellingen > Offerte-opvolging.
