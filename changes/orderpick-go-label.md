---
titel: Verzendlabel GO! maken bij het picken
---

## Nieuws
- Na "Picken afronden" kun je in de pickapp direct het GO!-label maken: de colli worden voorgesteld uit wat je hebt gepickt, je past ze zo nodig aan, en met één tik meld je de zending aan bij GO!. Daarna open je het label om te printen en rond je de order af.

## Changelog
Melding: TAK-0042. Poort `Orderpick\GoLabels` (implementatie `Webshop\SalesShipments\GoOrderLabels`), routes `/api/orderpick/orders/{order}/go[/prepare|/label]`, `UnitProposal::for` met aantallen per orderregel, kaart `OrderpickGoLabel` in het pickscherm.
