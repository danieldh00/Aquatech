---
titel: Winkelmodellen opgesplitst en rijen bewaren hun invoer
---

## Changelog
Melding: TAK-0308 deel 3. Geen gedragswijziging.
- `ShopCatalogue`, `NativeShopPages` en `OrderPageModel` (elk boven 800 regels) gesplitst met de traits `FeedValues`, `AccountShopPages` en `OrderApiMapping`.
- Bewerkbare rijen (tiers, leveringsregels, kortingsregels, transporteenheden, contactpersonen, vrachteenheden, extra zendingsbenen, site- en pagina-items) gebruiken een stabiele `rowKey` in plaats van de index; 9 bestanden uit de index-key-baseline.
- `signal` (annuleren bij verlaten van het scherm) in de lijst- en detailschermen van facturen en inkooporders.
- Factories bewust niet toegevoegd: geen enkele test heeft ze nodig (beslisladder stap 1).
