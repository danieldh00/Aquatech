# Stand 2026-12-17: hoofdbundel gesplitst

- **Hoofdbundel 50,0 → 44,7 KB gzip**; grens in `bundle-budget.mjs` van 50 naar 46 KB. De rest is Vue (27 KB) + vue-router (±9 KB) + eigen code (±8 KB): verder omlaag kan alleen met minder functies.
- **Schermtabel is een eigen chunk.** `router/screens.ts` (lijst van lazy imports met de preload-map van Vite, ±5 KB gzip) staat niet meer in de hoofdbundel. `routes.ts` laadt via `screenLoader(naam)`; `router/screens-lazy.ts` (hoofdbundel) laadt de tabel naast de sessiecontrole.
- **Eerste data blijft parallel.** `earlyData` in `screens-lazy.ts` start de data van Start, Portaal, Meldingen, Visma, Nieuws en Plannen meteen, niet pas na de tabelchunk.
- `navigation.ts` (menutabel) wordt in de guard lazy geladen; de router start die download samen met de sessie. Vue's kern is één chunk (`vue-core`): los gesplitst was het 1 KB zwaarder.
- Geen gedrag veranderd. Eerste bezoek: de schermcode start nu één kleine bestandsronde later (de tabelchunk, ±7 KB, daarna gecachet).
