# Mobiele app deel 5: artikel en aandacht nodig (Melding: TAK-0036)

1. **Wat er staat:** `/pwa/artikelen/:id` (recht `pwa.artikel`): voorraad, onderweg per inkooporder, prijzen, voorkeursleverancier, locatie, gereserveerd, knop Voorraad tellen. Startscherm: *Aandacht nodig* (vrije dagen ≤ 3, te laat, niet bevestigd na 3 dagen; max. 20) en *Recent vastgelegd* (laatste 8 gesprekken/foto's). Zoektreffers naar artikel of inkooporder openen in de app.
2. **Wat nog niet:** dagen instelbaar in Beheer (nu vast 3), pushmeldingen, logboek per leverancier, pc-inkooporderscherm toont nieuwe datums/logboek/foto's nog niet, /pwa-schermen in e2e, Picken en Tellen als eigen app-schermen.
3. **Keuzes van de bouwer:** artikeldata via de bestaande artikel-API; alleen "onderweg per order" en "aandacht" zijn nieuwe leesroutes.
4. **Handwerk voor de eigenaar:** recht *Mobiele app: artikel* aan rollen geven die het nodig hebben.

5. **Feedback eigenaar 2026-12-16 18:36 (zelfde PR):** de app toont alleen eigen schermen (menu uit `pwa-screens.ts`: Start, Inkoop, Magazijn met Picken/Ontvangen/Tellen in de app; zoeken alleen artikelen en inkooporders; geen links naar /app), logo = start, geen zijwaarts schuiven (iOS-datumveld), installatie-uitleg bij eerste keer openen, uitnodigingsmail via Beheer > Gebruikers (`POST /api/team/users/{id}/app-invite`). Vervalt: artikelknoppen Bestellen/Foto/Alle blokken/webshop en "Openen in het volledige scherm" bij een inkooporder.
