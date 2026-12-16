# Kleine artikel- en leveranciersbugs (Melding: TAK-0052, TAK-0054, TAK-0078, TAK-0050)

1. **TAK-0052:** geen code gevonden die "Laten leveren door leverancier" vanzelf aanzet (leveranciers koppelen, sub-artikel, prijslijst, importer geven allemaal uit). Test toegevoegd die dat vastlegt. Waarschijnlijke oorzaak: de optie stond al aan in de oude app (TAK-0022-test) en is mee-geïmporteerd. De lijst van artikelen waar het aan staat kan niet vanuit de sandbox worden opgehaald; die moet uit de productiedatabase komen (zie opmerking bij de melding).
2. **TAK-0054:** `SupplierCodes` geeft de volgende vrije code (L0003, ...), uniek per organisatie, ook bij gelijktijdig opslaan. Alleen `beheer` mag een code kiezen of wijzigen; het scherm waarschuwt eerst.
3. **TAK-0078:** voorraadblok bovenaan elk niet-groep artikel, ook zonder "Voorraad bijhouden"; mislukt het laden, dan staat er een melding met opnieuw proberen. Oorzaak voor ATN.PF230V13A niet lokaal te reproduceren (API geeft 200 voor een artikel zonder voorraadrij of laag); zie opmerking bij de melding.
4. **TAK-0050:** de twee fabrikantvelden zijn meerregelige velden die meegroeien (`UiTextarea grow`); regeleinden blijven bewaard (de PDF-schrijver breekt al op regeleinden af).
5. **Handwerk voor de eigenaar:** geen.
