---
titel: Uitleg bij velden achter een vraagteken
---

## Nieuws
- De uitleg bij velden, vinkjes en keuzes staat niet meer vast in beeld. Hij zit achter een klein vraagteken naast de naam van het veld: wijs het aan, klik of tik erop.
- Huidige waarden, berekende waarden, waarschuwingen en foutmeldingen blijven gewoon zichtbaar.

## Changelog
Uitleg achter een vraagteken (Melding: TAK-0592): nieuw onderdeel `UiHelp`, gebruikt door `UiField` (`hint`), `UiCard` (`help`) en bij vinkjes. Werkt met muis, klik, tik en toetsenbord, sluit met Escape of een klik elders en valt nooit buiten het scherm. `UiField` heeft een nieuwe eigenschap `status` voor tekst die zichtbaar moet blijven; de losse ⓘ-tekens zijn vervangen.
Naslag op de webshopfoto's (Melding: TAK-0594): een kleinere versie wordt geweigerd als de foto intussen is vervangen, en een mislukte achtergrondronde probeert het bij de volgende start opnieuw.
