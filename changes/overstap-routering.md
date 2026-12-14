---
titel: Alle schermen via de nieuwe app
---

## Nieuws
- [beheer] Alle schermen openen nu in de nieuwe app, ook de startpagina, werkorders, planning, portaal, orderpick en webshopbestellingen. Oude bladwijzers en links in mails blijven werken.

## Changelog
- `spa-routes.conf`: alle overige SPA-schermen (`/app/`, `/app/login`, werkorders, planning, afspraak, portaal, meldingen, klantdossiers, orderpick, bestellingen, retouren, zendingen, inkoop, profiel, eerste-start, Beheer-subpagina's, artikelen samenvoegen/omzetten/backorders). `/app/beheer/` zelf, `/app/api/` en de webshop blijven bij de oude app.
- nginx: `/app/mcp`, `/app/oauth/(register|authorize|token|revoke)` en `/.well-known/oauth-*` naar Laravel via `$laravel_uri` (`REQUEST_URI`); doorsturen van `/app/artikelen/`, `/app/klantdossier/`, `/app/webshop-bestellingen/`; `/app/sw.js` ruimt de oude service worker op.
- SPA: oude links `<module>/?id=<uuid>` gaan naar `/<module>/<uuid>` (`router/legacy-links.ts`).
- Rooktest uitgebreid.
