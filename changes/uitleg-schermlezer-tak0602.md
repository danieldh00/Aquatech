---
titel: Uitleg bij velden ook voor schermlezers
---

## Nieuws
- Een schermlezer leest de uitleg achter het vraagteken nu overal voor bij het veld zelf.

## Changelog
De uitleg achter het vraagteken en de status onder een veld zijn met `aria-describedby` gekoppeld op de 21 plekken waar dat nog ontbrak (Melding: TAK-0602). `UiHelp` geeft daarvoor `describedBy` aan zijn slot. Een test bewaakt de velden binnen `UiHelp` en `UiField`; staat een veld ernaast, dan verwijst het zelf naar het `id` van de uitleg.
