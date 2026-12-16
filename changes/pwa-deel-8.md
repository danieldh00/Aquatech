---
titel: Mobiele app met planning, werkbon, klanten, offerte, notities en facturen
---

## Nieuws
- [werkorders, planning] In de mobiele app staat nu de planning (dag en week). Met het recht Planning verzet je een werkorder of plan je er een in.
- [werkorders] Werkbon afmelden in de mobiele app: stappen afvinken, uren, materiaal, foto's en handtekening van de klant.
- [klanten] Klant opzoeken in de mobiele app, met bellen, mailen, route en direct een offerte.
- [voorraad] Voorraad checken in de mobiele app: zoeken of de barcode scannen.
- [offertes] Snelle offerte in de mobiele app: klant, artikelen en uren, opgeslagen als concept.
- [werkorders] Eigen taken en notities in de mobiele app, ingesproken of met een foto.
- [facturen] Openstaande facturen in de mobiele app, de oudste vervaldatum bovenaan.
- [voorraad] Hoeveel dagen vooruit de mobiele app waarschuwt bij Aandacht nodig stel je in bij Beheer > Instellingen > Mobiele app.
- [beheer] Elk onderdeel van de mobiele app zet je apart uit in Beheer > Modules. Een onderdeel verdwijnt ook als de module zelf uit staat.

## Changelog
- PWA deel 8 (Melding: TAK-0036): schermen Planning, Werkbon, Klanten, Voorraad, Snelle offerte, Notities en Facturen onder /pwa; hergebruiken bestaande API's.
- Moduleonderdelen `pwa-planning`, `pwa-werkbon`, `pwa-klanten`, `pwa-voorraad`, `pwa-offerte`, `pwa-notities`, `pwa-facturen`, `pwa-inkoop`, `pwa-magazijn` met eigen schakelaar.
- Rechten `pwa.planning`, `pwa.werkbon`, `pwa.klanten`, `pwa.offerte`, `pwa.notities`, `pwa.facturen`; de beheerdersrol krijgt ze via een migratie.
- Nieuwe tabel `notes` (eigen taken en notities met versleutelde foto) en routes `/api/notes`.
- Instelling `pwaAttentionDays` (standaard 3) voor Aandacht nodig; /pwa-schermen in de e2e-lay-out- en axe-controle; vinkjes in de app 24 px.
