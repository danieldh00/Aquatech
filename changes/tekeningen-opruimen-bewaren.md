---
titel: Ingediende tekeningen met offerte of wijziging blijven bewaard
---

## Nieuws
- [plannen.goedkeuren] De nachtelijke opruiming van ingediende tekeningen verwijdert alleen nog tekeningen waar 60 dagen na de controleaanvraag niets mee is gebeurd. Een tekening die na de aanvraag is aangepast, of waar al een verstuurde of geaccepteerde offerte bij hoort, blijft staan.

## Changelog
Melding: TAK-0126. `DrawingSubmissions::pruneStale` rekent vanaf `review_requested_at`, slaat plannen over met `updated_at > review_requested_at` en plannen met een offerte voorbij concept (zelfde eigenaar of `plan_id`); indienen zet `updated_at` gelijk aan het aanvraagmoment. Test in `DrawingSubmissionTest`.
