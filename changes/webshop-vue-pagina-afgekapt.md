---
titel: Webshop in nieuwe techniek: pagina's niet meer afgekapt
---

## Nieuws
- Webshop (nieuwe techniek): de pagina's in de nieuwe techniek toonden soms geen menu, account en winkelwagen en liepen scheef. Dat is hersteld.

## Changelog
- New shop pages (Melding: TAK-0174): `provideShop` fills `layout.can` from the visitor flags when the storefront that built the view model is older than the page (separate releases); a missing flag counts as no right. `ssr.ts` now fails the render when a component reports an error (`render-guard.ts`), because Vue's server renderer otherwise returns a cut-off page with status 200. Tests in `render-guard.test.ts`.
