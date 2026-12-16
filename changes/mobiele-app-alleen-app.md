---
titel: Mobiele app: alleen de eigen schermen, installatie-uitleg en uitnodiging
---

## Nieuws
- [beheer] De mobiele app (/pwa) toont alleen nog de eigen schermen: het ☰-menu heeft Start, Inkoop (Gesprek vastleggen, Inkooporders) en Magazijn (Picken, Ontvangen, Tellen). Zoeken vindt artikelen en inkooporders. Niets in de app opent meer de pc-schermen. Tik op het logo om terug te gaan naar het beginscherm.
- [beheer] Bij de eerste keer openen legt de app uit hoe je hem op het beginscherm van je iPhone of Android-telefoon zet.
- [beheer] Beheer > Gebruikers > *Uitnodiging mobiele app*: mail een collega het adres van de app met dezelfde uitleg. De rol van die collega moet het recht *Mobiele app* hebben.
- [beheer] Op de iPhone schuift de pagina niet meer opzij door een datumveld.
- [beheer] De mobiele app werkt zichzelf bij: staat er een nieuwe versie klaar, dan laadt de app die zodra je hem weer opent of naar een ander scherm gaat. Alleen als je iets aan het invullen bent, vraagt een balk om te tikken, zodat er niets verloren gaat. Het icoon op het beginscherm is er nu ook (verwijder de app één keer van het beginscherm en zet hem er opnieuw op).

## Changelog
Melding: TAK-0036. Menu en snelknoppen uit `frontend/src/pwa/pwa-screens.ts` (vervangt `menu-links.ts` en `quick-links.ts`); Picken, Ontvangen en Tellen tonen de orderpick-schermen in de app (`PwaWarehouseView`). Zoektreffers die de app niet opent vallen weg. Installatie-uitleg `PwaInstallTip` (onthouden in localStorage, niet getoond als de app van het beginscherm draait). `POST /api/team/users/{user}/app-invite` (recht `beheer`, module `pwa`, eigen limiet 5 per minuut, 422 als de rol het recht `pwa` niet heeft), mail `AppInviteMail` met `app.url` + `/pwa/`, audit `team.user_app_invited`. Datumvelden in de app met `appearance: none`, en `overflow-x: clip` op de pagina. Nieuwe versie: `frontend/src/pwa/app-update.ts` vergelijkt `GET /api/status` bij terugkeer naar de voorgrond en elke 10 minuten, `PwaUpdateBanner` laadt opnieuw (bij invoer eerst een tikbalk). Manifest en icoon in `pwa/index.html` wijzen weer naar `/pwa/` (Vite zette er `/app/` voor; plugin `pwa-public-urls` in vite.config.ts, smoke-test controleert het).
