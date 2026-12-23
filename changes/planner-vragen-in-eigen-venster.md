---
titel: Vragen in de Beregeningsplanner in een venster van de app
---

## Nieuws
- [plannen.inzien, beheer] De Beregeningsplanner stelt vragen nu in een venster van de app zelf, met knoppen die zeggen wat er gebeurt. Is een plan ergens anders gewijzigd, dan kies je tussen "Mijn versie als kopie bewaren" en "Nieuwste versie openen".

## Changelog
The planner and the page editor use the shared dialog instead of `confirm` and `prompt` (Melding: TAK-0453). `ask-confirm.ts` has a new `askText`, and a question can name its cancel button. Keys pressed in an open question no longer reach the drawing.
