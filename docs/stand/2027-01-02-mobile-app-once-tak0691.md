# Every item of the mobile app once (Melding: TAK-0691)

- Owner's choice 2027-01-02: tiles on Start only for what is not in the bottom bar, "Meer" is gone.
- `placeScreens` (frontend/src/pwa/pwa-screens.ts) gives the bar Start and the first three screens the user may open; the rest and always "Gesprek vastleggen" are tiles. A test walks every combination of rights: each screen is reachable exactly once.
- The number of aanvragen to answer was only on the tile; it is now a number at the tab too.
