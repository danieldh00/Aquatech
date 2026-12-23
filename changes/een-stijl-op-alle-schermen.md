---
titel: Eén stijl op alle schermen
---

## Nieuws
- Datums en bedragen zien er overal in de app hetzelfde uit: 12 dec 2026 en € 12,10.
- De knop om een lijst naar Excel te halen heet overal "Exporteer naar Excel" en is wit. De groene knop is de belangrijkste knop van het scherm.
- Verwijderen is overal een rode knop, en titels, tabbladen en tekstvakken hebben op elk scherm dezelfde vorm.
- Vraagt de app of je iets zeker weet, dan gebeurt dat in een venster van de app zelf.
- Webshop: de tekst op de groene knoppen is beter leesbaar, en een geannuleerde bestelling is niet meer groen.

## Changelog
One style on all screens. New shared parts: `askConfirm` (question in `UiDialog` instead of `window.confirm`), `UiTabs` (underlined
page tabs) and `shortDay` (a day as "12 dec 2026"); view switches use `ChoiceSwitch`. Main buttons, page and card titles, text
areas and delete buttons follow the most used style. `LocalDay::label` gives the open tasks the same dates. Webshop buttons use
the dark shop green (white text at 4.5:1 or more).
Melding: TAK-0442.
