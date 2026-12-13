# Stand 2026-12-13: componenten en Klanten gelijk aan oud

- Ui-componenten (UiButton, UiInput, UiSelect, UiTable, UiPill, UiCard, UiPageHeader, UiPager) naar de maten en kleuren van de oude app (zie ADR 0125).
- UiTable: slot `head-<kolom>` voor een eigen kopcel (selectievakje). UiPager: `unit` en `simple` voor de oude paginabalk.
- Kopbalk op modulepagina's is 42 px (klasse `page-slim` op body, alleen vanaf 900 px) met de paginatitel; het dashboard houdt 60 px.
- Klanten: filterrij, selectiebalk, kolommen Naam/Bedrijf/Adres/E-mail/Telefoon/Groep.
- Open voor Klanten: "Exporteer naar Excel" en "Verwijderen…" in de selectiebalk (geen eindpunt), menu-items Mijn portaal/Klantdossiers/Hoofdbeheer.
