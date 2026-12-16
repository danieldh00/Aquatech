# Mobiele app deel 7: knoppen binnen handbereik (Melding: TAK-0036)

1. **Wat er staat:** keuze van de eigenaar (2026-12-16 22:36): optie A en B. Elk scherm behalve Start heeft een actiebalk boven de tabbalk met de terugpijl en de hoofdacties van het scherm. Inkooporder: Gesprek + Nieuwe datum. Artikel: Voorraad tellen. Ontvangen: Ontvangen zonder inkooporder als knop. Start: Aandacht nodig/Recent bovenin, tegels met icoon en zoeken onderin. Naam in de balk is een avatar met initialen. Picken/Ontvangen/Tellen hebben in de app geen Vernieuwen-knop meer en verversen zelf. Tabbalk: max. 5 plekken, daarna "Meer".
2. **Wat nog niet:** restyle van Order/Artikel/Gesprek (kaarten, lege staten), aan/uit per app-onderdeel in Beheer, e2e voor /pwa.
3. **Keuzes van de bouwer:** de orderpick-schermen blijven één code voor pc en app; `inPwa()` (body.pwa) bepaalt of de knop in de actiebalk staat (`usePwaActions` in `src/pwa/in-pwa.ts`; geen Teleport, die maakt de hoofdbundel groter dan 50 KB).
4. **Handwerk voor de eigenaar:** geen.
