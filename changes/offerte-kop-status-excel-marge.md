---
titel: Offerte-editor: kopknoppen en marge zoals in de oude app
---

## Nieuws
- De offerte heeft in de kop een statuskeuze, PDF / afdrukken, Excel en een menu ⋯ (Versturen, Kopie maken, Archiveren, Verwijderen), zoals in de oude app.
- De marge staat als drie kaarten (Opbrengst, Kosten, Marge) met een gele waarschuwing voor regels zonder kostprijs.

## Changelog
- Frontend: autosave van een bestaande offerte (geen Opslaan-knop meer, "Opgeslagen" in de kop; Nieuwe offerte maakt de offerte meteen aan). OfferteView kop met statusselect (bevestigingsdialoog blijft), Excel-export (`quote-excel.ts`, bedragen uit de server), menu ⋯; kaart Status verdwijnt zonder verstuurd/fout/archief; margekaarten.
- Frontend: adres en afleveradres van de offerte via postcode en huisnummer (BAG, `AddressLookupFields`); het adres zelf is alleen-lezen zoals in de oude app.
- Frontend: sectiekop in de regels met het sectietotaal rechts; knoppen "+ Regel materiaal / arbeid / overig".
