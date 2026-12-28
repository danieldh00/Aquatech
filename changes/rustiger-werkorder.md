---
titel: Rustiger scherm voor een werkorder
bump: minor
---

## Nieuws
- [werkorders.inzien] Een werkorder opent nu met een samenvatting: bovenaan de volgende stap met één knop, daaronder klant en planning. De rest staat eronder als regels met een korte samenvatting; klik op een regel om hem te openen.
- [werkorders.bewerken] Klant en planning wijzig je met "Bewerken". Heb je iets getypt, dan staat Opslaan onderaan in beeld en zie je op een dichte regel "Niet opgeslagen".

## Changelog
The work order screen opens as a summary: `WorkOrderNextStep` (rules in `next-step.ts`), read cards for customer and planning with their own
edit mode, and all other parts as closed lines in three groups. New shared components `UiFoldGroup` and `UiFoldCard`; a closed part stays mounted and shows unsaved input or an error.
Melding: TAK-0472.
