---
titel: Meer ruimte op de schermen en kleine verbeteringen
---

## Nieuws
- Velden, meldingen, kaarten en knoppen staan nergens meer tegen elkaar aan, ook niet in vensters zoals "Definitief verwijderen" en op Mijn profiel.
- Het takenblok en de bel tonen alleen taken die je zelf kunt doen.
- [magazijn.inzien] Orderpick: bij "Ontvangen zonder inkooporder" is de naam van het artikel goed leesbaar, en een telling zonder verbinding wordt meteen verstuurd zodra er weer verbinding is, ook als je in een locatie bezig bent.
- [offertes.inzien] De online offerte heeft de kleuren van de soort (Handel of Installatie) en zegt bij de knop "Akkoord geven" wat er nog mist.
- [beheer] Het voorbeeld bij Mailteksten toont het logo weer.
- [werkorders.inzien] Een lange omschrijving in de nacalculatie loopt door op de volgende regel.

## Changelog
Spacing solved in the shared styles (dialogs, plain forms, table cells, `--space-*` variables that were used but never
defined) with an automatic check on every screen and dialog at 1440 and 375 px. Used or expired shop reset links say so
when opened, without telling whether an account exists. Open tasks need the right to edit. Orderpick sends its queue from
every screen. Online quote: errors at the button, colours of the kind. Mail text preview embeds the logo.
Melding: TAK-0426, TAK-0429, TAK-0430, TAK-0431.
