# Status 2026-12-13: Beheer > Webshop-inhoud in the SPA (part B)

- New screen `/beheer/webshop/inhoud` (Beheer chunk `router/screens-beheer.ts`, nav section Webshop) on the API of ADR 0138.
- Tabs as in the old screen: *Startpagina en gegevens* (all site blocks), *Pagina's* (own pages, Over ons and legal pages from the shop texts, block editor with text/image/products/FAQ/button), *Afbeeldingen* (upload, gallery, delete).
- Per part: Concept opslaan, Voorbeeld bekijken, Publiceren, Concept weggooien, Vorige versie terugzetten.
- Pictures in rich text are `media:<id>` on the server and an API address in the editor (`bodyForEditor`/`bodyForServer`).
- Old vs new screenshots (1440 + 375): `design-pariteit/beheer/{oud,nieuw}/webshop-inhoud-*` in the project files.
- Not yet: the *Menu* tab (part C) and the "webshop staat uit" notice of the old screen (no storefront flag in the new view).
