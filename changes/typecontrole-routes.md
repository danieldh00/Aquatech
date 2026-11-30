---
titel: Typecontrole voor de API-routes
---

## Changelog
Tweede stap van de stapsgewijze typecontrole: alle `*-routes.js`-bestanden en nog 16 andere bestanden doen nu mee met `// @ts-check` (de lijst `tools/typecheck-baseline.json` is korter: 100 bestanden over).
- `src/express-types.d.ts` (alleen typen) vult het Express-verzoek aan met wat `server.js` erop zet (`req.tenantId`, `req.user`, …), zodat de routebestanden die kennen.
- JSDoc-typen van middleware (`createRateLimiter` e.a.) en enkele resultaatvormen rechtgezet; geen gedragswijziging.
