---
titel: Klanten openen hun overgenomen plannen weer
---

## Nieuws
- [portaal] Een klant opent, bewerkt en biedt ter controle aan de plannen die uit de oude app zijn overgenomen; de link in Mijn portaal geeft geen foutpagina meer.

## Changelog
- Melding: TAK-0121. `PlanStore::find` en `PlanView::list` tellen naast `owner_id` ook plannen van de klantkaart van het account (`customer_id` via `customers.user_id`, niet geanonimiseerd); verwijderen door de eigenaar volgt dezelfde regel (`PlanStore::isOwner`). Een andere klant krijgt nog steeds 404.
