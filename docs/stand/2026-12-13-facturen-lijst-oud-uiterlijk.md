# Facturenoverzicht gelijk aan de oude app

**Wat er staat:** het overzicht `/facturen` heeft de indeling van de oude pagina: vier kaarten (openstaand, over de vervaldatum, gefactureerd deze maand, concepten), tabbladen (Facturen, Debiteuren, Visma, Export boekhouding, Instellingen), filterbalk op één rij, selectiebalk met bulk-mail en Excel-export van de selectie of de pagina, en de kolommen Datum, Excl. btw, Verstuurd en Boekhouding. De tab Export boekhouding is `?tab=export` met eigen periode en "alleen nog niet geëxporteerd". Backend: `stats` en per regel `send_error`, `reminder`, `visma` in `ListInvoicesController`.

**Wat nog niet:** sorteren op kolomkop, het archiefkeuzeveld van de oude lijst, "Webshopbestellingen ophalen" (in de nieuwe stack gaat dat automatisch), zoeken op werkordernummer. De tabs Debiteuren, Visma en Instellingen zijn nog aparte schermen zonder tabbalk (volgende PR's).

**Keuzes:** bulk-mail en Excel-lijst draaien in de browser op de getoonde pagina (zoals de oude lijst die alles had geladen); de kaarten tellen over alle facturen, ongeacht het filter.

**Handwerk voor de eigenaar:** geen.
