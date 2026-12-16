---
titel: Mails van AquaTech Hub komen minder in de spam
---

## Nieuws
- [beheer] Het logo in de mails staat niet meer als ingebed plaatje in elke mail, maar wordt opgehaald van de app zelf. Dat scheelt spamfilters.
- [beheer] De uitnodigingsmail voor een nieuw account noemt nu wie je heeft uitgenodigd, wat AquaTech Hub is, toont de link ook als gewone tekst en zegt hoe lang de link geldig is.

## Changelog
- Mail-logo via publiek adres `/api/mail-logo/{hash}.png` in plaats van base64 in de HTML.
- Uitnodigingsmail (SetPasswordMail) met uitnodiger, bedrijfsnaam, uitleg en link als tekst.
