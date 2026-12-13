# Stand 2026-12-13: orderpick Tellen

## Wat er staat
- Tab Tellen: `/orderpick/tellen` (locaties van de lopende telling met voortgang en hertellen) en `/orderpick/tellen?locatie=<naam>` (een locatie; lege naam = Geen locatie).
- Per locatie: scannen (scanner of camera), regel kiezen, losse stuks plus verpakkingen invullen met totaal, Opslaan of Niets aanwezig (0). Een lege invoer is nooit 0. Elke ingave heeft een eigen sleutel (`client_id`), een mislukte verzending houdt dezelfde sleutel; opnieuw tellen mag (laatste telling geldt).
- Blind: de API geeft nooit verwacht aantal, verschil of prijs; de blinde regels geven wel `packagings` (naam, factor) en de locaties `recount`.

## Wat nog niet
- Tellen zonder verbinding (volgt met offline picken).

## Old/new comparison (1440 + 375)
Shots: /mnt/project-files/design-pariteit/orderpick/{old,new}. Done: segmented mode bar, location chip, full-width OK/Niet geleverd/Opslaan actions, no mode bar inside a location. Still different: old uses a narrow centered column and a chrome-less scan input; new keeps the shared card style of the pick screens; line list rows are cards with a status mark in old, pills in new.
