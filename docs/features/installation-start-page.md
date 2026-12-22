# Installatie (start page of the menu group)
The menu group "Installatie" (Werkorders, Planning, Beregeningsplanner, Plannen, Urenstaat, Resultaat per project, Meldingen) opens a start page: a button per screen of the group, the counters vandaag gepland, open werkorders, nog in te plannen and akkoord zonder werkorder, the work orders of today and the rest of the week, and the accepted quotes without a work order with "Werkorder maken" per row. Never a price, total or hourly rate.
Where: frontend/src/views/werkorders/InstallatieView.vue (`/app/installatie`), frontend/src/navigation.ts (group with `to`), backend/app/Domains/Dashboard/InstallationOverview.php (`GET /api/installation`)
Melding: TAK-0351

- Every block follows its own right and module and is null without them; the page itself needs one of `werkorders.inzien`, `planning.inzien`, `plannen.inzien`. Quotes of others need `offertes.alle`.
- A new block is one more key in `InstallationOverview::for` and one more card in the view. A new screen for the installation work goes in this menu group.
- A menu group with `to` has a link as head: a click opens the page and unfolds the group, and never folds it. The buttons on the page come from the same list, so a new menu item shows up there too.
