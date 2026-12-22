# Rights per person, menu Installatie, menu button in the planner (TAK-0350, TAK-0351, TAK-0352)

## What is there
- Rights per person on top of the role, purchasing and margins locked to Beheerder, article price and project amounts split,
  receipt without a price (ADR 0171, migration 0655). Guards: `PersonalRightsTest`, `PersonalRightsMigrationTest`,
  `ReceiptWithoutPriceTest`, `SensitiveDataTest`.
- Menu group Installatie with a start page (`docs/features/installation-start-page.md`).
- Planner page without the icon rail; the button "Menu" opens the main menu over the drawing.

## What is not there yet
- A separate list of receipts booked by employees (nice to have of TAK-0350). Artikelen > Mutaties shows them with the name.
- The counter "nog in te plannen" opens the agenda, which lists those work orders; the work order list has no such filter.

## Choices of the builder
- See ADR 0171. Quotes with an accepted status and a sales order but no work order stay in the list until they are archived.

## Work for the owner
- After the update: own roles lose Inkoop, purchase prices, margins and costing. Give receiving staff Voorraad: Bewerken.
