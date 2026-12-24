---
titel: Pagina bewerken slaat na een gesloten vraag altijd zelf op
---

## Nieuws
- [webshop.bewerken] Pagina bewerken: ook wat je direct na het sluiten van de vraag over een andere versie typt, wordt nu vanzelf opgeslagen.

## Changelog
The autosave of the live page editor looks at the open conflict question when it saves, not when the change is made. The browser hides that dialog
up to a frame before its `close` event, and a change in between was not saved by itself.
Melding: TAK-0460.
