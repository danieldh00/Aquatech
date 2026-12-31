---
titel: Zien en kiezen wat bij Aquatechshop en Aquatechservice hoort
bump: minor
---

## Nieuws
- Het menu laat zien wat bij Aquatechshop hoort (blauw), wat bij Aquatechservice (oranje) en wat voor allebei is. Bovenin kies je Beide, Aquatechshop of Aquatechservice; op een smal scherm staat die keuze in het menu.
- Kies je een onderdeel, dan verdwijnt het andere uit je menu en staan offertes, bestellingen, werkorders en facturen meteen op de juiste soort. De Hub onthoudt je keuze.
- Klantdossiers staat nu onder Installatie, en linksboven staat voortaan de naam AquaTech Hub.
- [klanten.bewerken] Typ je door in de notitie van een aanvraag terwijl die wordt opgeslagen, dan blijft staan wat je typt.

## Changelog
Parts of the company (Melding: TAK-0621): `src/part.ts` holds the choice per user, `forPart` and `zonesOf` in `navigation.ts` group the menu of the app and the planner, and `usePartKind` sets the filter Soort of the four lists. No change in rights or API.
