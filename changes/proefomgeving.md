---
titel: Proefomgeving van de nieuwe app verversen
---

## Nieuws
- [beheer] In Beheer > Systeem > Updates staat de knop *Proefomgeving verversen* zodra de proefomgeving van de nieuwe app is ingericht. Hij zet een verse kopie van de gegevens in de proefomgeving en toont de voortgang.

## Changelog
- Servertaak `025-proefomgeving-nieuwe-stack`: zet de nieuwe stack als `hub-proef` naast de oude app (eigen database met een kopie van productie, eigen subdomein achter Cloudflare Access, ADR 0095) en installeert de systemd-units voor verversen en bijwerken.
- `platform/proefomgeving.js` + `proefomgeving-routes.js`: `GET /api/admin/proefomgeving` en `POST /api/admin/proefomgeving/verversen` (alleen `canUpdate`, 6 per uur, audit `proefomgeving_verversen`); de app schrijft alleen `update/request/proef-verversen.json` en leest `update/status/proef.json`.
- Kaart in Beheer > Systeem > Updates (`beheer/updates.js`), alleen zichtbaar als de proefomgeving is ingericht.
