---
titel: Werkbon zonder verbinding en voorraad die klopt
bump: minor
---

## Nieuws
- [werkorders.inzien] Uren en materiaal boeken in de mobiele app kan nu ook zonder verbinding. De boeking wacht op je telefoon en wordt vanzelf één keer geboekt.
- [werkorders.inzien] Je werkrapport, snelle offerte en gesprek zijn terug nadat de app dicht was.
- [werkorders.inzien] Op de werkbon vul je je uren in met "Volgens planning" en haal je een eigen boeking weg.
- [voorraad.inzien] De voorraad en de waarde zijn te bekijken op een datum die je kiest, ook in Excel.
- [voorraad.inzien] Gereserveerd laat zien voor welke order en klant iets vaststaat, en Mutaties linkt naar het document erachter.
- [voorraad.inzien] Na een ontvangst zie je welke orders op deze goederen wachtten. De oudste order is het eerst aan de beurt.
- [voorraad.inzien] Een telling kan alleen de locaties bevatten die je kiest.

## Changelog
- One offline queue (`frontend/src/offline/queue.ts`) for work orders and the orderpick app, sent and shown by the shell. Bookings on the Werkbon in the mobile app go through it. Drafts on the phone per user (Melding: TAK-0542).
- Stock on a date, owners of reservations, documents behind movements, waiting orders in turn after a receipt, counting per location and a daily check of stock against movements, layers and reservations (Melding: TAK-0543).
