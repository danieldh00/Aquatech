# ADR 0015: De webshop blijft voorlopig server-gerenderd

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
De huidige server-gerenderde webshop blijft. Hij wordt gevoed door de nieuwe API: catalogus, prijzen, wagen, afrekenen en accounts. De app erachter wordt de SPA.

In golf 4 wordt één productpagina met de nieuwe componenten gebouwd via Inertia met SSR en gemeten tegen de oude pagina. Haalt die het snelheidsdoel (ADR 0014), dan wordt de shop herbouwd. Zo niet, dan blijft de oude shop.

Tot dan delen shop en app één huisstijlbestand: kleuren, lettertype en maten.

## Reden
Een webshop moet snel zijn bij de eerste lading en vindbaar zijn; een SPA is daar het zwakst (ADR 0014, regel 5). De keuze voor herbouw hangt daarom af van een meting, niet van een aanname.

## Gevolg
- Node blijft draaien voor de shop. `hub/` kan na de cutover nog niet helemaal weg.
- De prijs- en bestelregels verhuizen naar de API; de shop rekent zelf geen prijzen meer (ADR 0016).
- De webshop blijft noindex tot go-live.
