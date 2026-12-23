---
titel: Weergave, voorraad en verloren invoer hersteld
---

## Nieuws
- [instellingen.inzien] Modules aan/uit: een schakelaar die uit staat, is weer goed zichtbaar.
- [werkorders.inzien] Werkorders: de filters staan naast elkaar, net als bij Offertes en Facturen.
- [werkorders.inzien] Mobiele app: de knoppen onderaan bij Planning en bij een klant zijn helemaal leesbaar.
- [verkooporders.inzien] Webshoprapportage: artikelen zonder voorraadbeheer tellen mee met hun kostprijs. Een retour van zo'n artikel boekt geen voorraad meer.
- [plannen.inzien] Beregeningsplanner: wissel je van plan, dan worden je laatste wijzigingen eerst bewaard. Lukt dat niet, dan krijg je een vraag.
- [offertes.inzien] Installatie-offerte: kilometers die je typt tijdens het opzoeken van de afstand, blijven staan.
- Webshop: het zoekveld in de Kennisbank ziet eruit als de andere velden.

## Changelog
Display: the Modules and Nieuws screens used CSS variables that only the planner defines; `css-variables.spec.ts` now checks
the app and the planner apart. Stock: `SalesReport` falls back to the cost price for articles without stock keeping and
`StockReturnStock` skips them; saving a composition repeats its check under a lock per organisation. Lost input: the planner
waits for the save before it switches plans and the unsaved draft in the browser is saved before a plan from the list opens; a
late automatic distance lookup no longer replaces typed kilometres.
Melding: TAK-0441, TAK-0446, TAK-0448.
