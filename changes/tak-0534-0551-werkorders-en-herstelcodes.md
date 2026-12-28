---
titel: Werkorders en mobiele app raken geen invoer meer kwijt
---

## Nieuws
- [werkorders.inzien] Factuur maken en Werkbon / PDF slaan eerst op wat je hebt ingevuld. Waarschuwingen bij het maken van de factuur zie je op het concept.
- [werkorders.inzien] Heeft een collega de werkorder intussen gewijzigd, dan blijft bij Opnieuw laden staan wat je zelf had ingevuld.
- [werkorders.inzien] Verlaat je een werkorder met ingevulde uren, materiaal, meerwerk, nacalculatie of een bericht aan de klant, dan vraagt AquaTech dat eerst.
- [werkorders.inzien] Uren of materiaal die na het herstellen van de verbinding niet geboekt konden worden, staan met de reden op Vandaag en op het startscherm van de mobiele app.
- [planning.inzien] Een klus van meer dagen verschuift in zijn geheel, ook als je hem op de tweede dag oppakt. Staat de planning op één uitvoerder, dan krijgt een klus zonder uitvoerder die meteen.
- [planning.inzien] Een klant kan een afspraak alleen bevestigen voor het moment dat hij ziet. Is die verzet, dan ziet hij eerst het nieuwe moment.
- [mobiel.app] Op de werkbon kies je bij uren Werk, Reistijd of Meerwerk. De mobiele app vraagt het voordat ingevulde tekst verdwijnt, en zegt het als uitloggen niet lukt.
- Nieuwe herstelcodes maken vraagt je wachtwoord en een code uit je authenticator-app.

## Changelog
Melding: TAK-0534 en TAK-0551 (auditbevindingen).
- Werkorder: opslaan vóór factuur en afdruk; dezelfde sleutel bij een nieuwe poging om te boeken; een mislukte verversing lijkt niet meer op een mislukte boeking; samenvoegen van ingevulde onderdelen na een conflict; alle onderdelen met eigen invoer doen mee in de vraag bij verlaten.
- Planning: `movedStart` verschuift een meerdaagse klus vanaf de opgepakte dag; het filter op uitvoerder vult een lege uitvoerder.
- Afspraakpagina: `respond` vraagt het getoonde moment en antwoordt 409 `moment_changed` als het is gewijzigd.
- Mobiele app: soort uren, vraag bij verlaten en uitloggen, melding bij mislukt uitloggen, en Snelle offerte slaat geen prijzen van een andere klant of soort op.
- Geweigerde offline boekingen staan op Vandaag en het startscherm (`QueuedBookings`).
- Tweestapsverificatie: de herstelcodes zijn na het instellen niet meer met alleen het wachtwoord te zien of te vernieuwen; nieuwe route `POST /api/account/two-factor/recovery-codes`.
- Bestelling: twee wijzigingen binnen dezelfde seconde staan in het logboek altijd met de nieuwste bovenaan.
