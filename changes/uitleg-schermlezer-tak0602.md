---
titel: Uitleg bij velden ook voor schermlezers
---

## Nieuws
- Een schermlezer leest de uitleg achter het vraagteken nu overal voor bij het veld zelf.

## Changelog
De uitleg van `UiHelp` is op de laatste tien plekken met `aria-describedby` aan het veld gekoppeld (Melding: TAK-0602). `UiHelp` geeft daarvoor `describedBy` aan zijn slot, en een test bewaakt dat elk veld de koppeling heeft.
