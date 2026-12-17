---
titel: Mobiele app: factuur openen, accountmenu onder je initialen, niet meer uitzoomen
---

## Nieuws
- Een openstaande factuur in de mobiele app is nu aan te tikken: je ziet klant, regels, totalen en opent de pdf.
- Het menu met Meldingen en Uitloggen opent links, direct onder je initialen.
- Je kunt in de mobiele app niet meer in- of uitzoomen met twee vingers.

## Changelog
Melding: TAK-0150 (vervolg). `PwaInvoiceView.vue` + route `/facturen/:id` (alleen lezen, `fetchInvoice`, pdf via `downloadInvoicePdf`); `PwaInvoicesView.vue` linkt elke rij naar de factuur. `PwaApp.vue`: `.pwa-account-card` links uitgelijnd, `touch-action: pan-x pan-y`. `main.ts` stopt de iOS `gesture*` events.
