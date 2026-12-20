# Stand: winkelmodellen splitsen, rowKey en signal (TAK-0308 deel 3)

## Wat er staat
- Backend: `ShopCatalogue` 1017 -> 913, `NativeShopPages` 1058 -> 783, `OrderPageModel` 823 -> 596 regels, via traits in `Storefront/Models`. PHPStan, Pint en de unit- en shoptests groen (de pariteitstests tegen het oude hub zijn al eerder overgeslagen).
- Frontend: `utils/row-key.ts`; 9 bestanden uit de index-key-baseline; `signal` in FacturenView, FactuurView, InkoopordersView, InkooporderView.

## Wat nog niet
- Resterende 17 index-keys staan op alleen-lezen lijsten (server-data); a11y-baselinebestanden in `eslint.config.ts`; `signal` in overige schermen.
- Factories: bewust niet gebouwd, geen gebruiker.

## Keuzes van de bouwer
- Traits in plaats van nieuwe klassen: de private statische helpers blijven via `self::` bereikbaar, dus geen gedragsrisico.

## Handwerk voor de eigenaar
Geen.
