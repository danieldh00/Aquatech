# Stand: grote schermen opgesplitst (TAK-0308 deel 2)

## Wat er staat
- `FactuurView` 1256 -> 652 regels, `InkooporderView` 1167 -> 706, `ArtikelView` 1576 -> 992 regels, door onderdelen met `defineModel` (geen gedragsverandering).
- Unit, type-check, lint en e2e (layout + axe, 1440 en 375) voor de drie schermen zijn groen.

## Wat nog niet
- Shop-modellen `NativeShopPages` (1058), `ShopCatalogue` (1017), `OrderPageModel` (823).
- Factories (1 modelfactory), resterende index-keys op bewerkbare rijen, a11y-baselinebestanden, `signal` in de overige schermen.

## Keuzes van de bouwer
- Geen provide/inject nodig: de zoekstatus is lokaal gemaakt in het onderdeel dat hem gebruikt; gedeelde toestand gaat via `defineModel`.

## Handwerk voor de eigenaar
Geen.
