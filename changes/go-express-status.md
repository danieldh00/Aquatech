---
titel: GO! Express-status volgt de zending
---

## Nieuws
- [voorraad] Een transportopdracht die bij GO! Express is aangemeld, vraagt elk uur de laatste status op bij GO! (aangemeld, opgehaald, onderweg, afgeleverd of probleem). Bij een verkoopzending komt de volglink van GO! erbij, en de zending gaat vanzelf naar onderweg en afgeleverd: de klant krijgt dan de mail van dat moment, als die aanstaat.

## Changelog
- Nieuw: `Transport\Go\GoTracking` (uurtaak `transport-go-status`): leest de status per vrachtbrief (max. 200 per ronde, 30 dagen), vertaalt die naar een vaste status en laat de verkoopzending volgen via `SalesShipments::update` (volglink, onderweg, afgeleverd met klantmail). Een geweigerde inlog stopt de ronde. Melding: TAK-0035 (deel 4).
