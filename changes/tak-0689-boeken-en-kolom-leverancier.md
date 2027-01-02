---
titel: Bestanden bij een ontvangst en de kolom Leverancier
---

## Nieuws
- [gegevens.inkoopprijzen] Boek je bij Voorraad boeken een Excel zonder aantallen, dan blijven gekozen bestanden klaarstaan voor de volgende ontvangst.
- [artikelen.importexport] Nieuwe artikelen inlezen uit Excel werkt weer. De controle stopte met "De server gaf een onverwacht antwoord".
- [artikelen.importexport] Het importbestand voor nieuwe artikelen mag nu ook een kolom "Leverancier" met de naam hebben. In het voorbeeldbestand heet de kolom met het nummer "Nummer leverancier".

## Changelog
`POST /api/stock/bulk-book` geeft `receipts` terug, het aantal echt geboekte ontvangsten; alleen dan opent de kaart "Bestanden bij deze ontvangst". De kop "Leverancier (nummer)" in het importbestand voor nieuwe artikelen viel samen met "Leverancier" en heet nu "Nummer leverancier". Het scherm verwachtte bij deze import de velden `hidden` en `sheet`, die alleen de gewone import stuurt. Melding: TAK-0689.
