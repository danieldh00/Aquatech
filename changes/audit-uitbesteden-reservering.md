---
titel: Aangenomen opdracht reserveert direct voorraad
---

## Nieuws

- Neemt een organisatie een uitbestede opdracht aan, of bevestigt de uitbesteder een aanvraag, dan is het materiaal van die werkorder meteen gereserveerd in de voorraad van de ontvanger. [uitbesteden]

## Changelog

- FU-34: `registerOutsourcingRoutes` krijgt `onWorkOrderCreated` (= `stock.onWorkOrderChange`) en roept die aan na aannemen en bevestigen. De eigenaar bij bevestigen wordt nog op weergavenaam gezocht (een vaste aanvrager-id vraagt een migratie; blijft open).
