---
titel: Mollie staat nu bij Koppelingen
---

## Nieuws
- [beheer] De Mollie-sleutel en het webadres van de webshop staan nu op een eigen scherm onder Beheer > Koppelingen > Mollie, net als de andere koppelingen. Een al opgeslagen sleutel en webadres blijven gewoon werken.

## Changelog
- Melding: TAK-0328. New screen `MollieView.vue` (route `/beheer/koppelingen/mollie`, right `beheer`, module `webshop`) with the existing settings `mollieApiKey` and `shopPublicUrl` via the shared `SettingsForm`; section "Webshop: online betalen" removed from Instellingen. Same setting keys, so no migration and no change to the payment flow. Beheer search finds Mollie under Koppelingen; Webshop > Betalen points to the new place.
