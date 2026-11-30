---
titel: Akkoord zet altijd werkorder en aanbetaling klaar
---

## Nieuws

- Een offerte die meteen als akkoord wordt aangemaakt krijgt nu ook de werkorder en de aanbetalingsfactuur. Als het klaarzetten van de werkorder mislukt, wordt de aanbetalingsfactuur toch gemaakt. [offertes]

## Changelog

- TE-10: `POST /api/quotes` met status akkoord roept `afterAccepted` aan; in `onAccepted` (server.js) vangt elke stap zijn eigen fout op.
