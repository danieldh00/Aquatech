---
titel: Te groot bestand meteen gemeld, planner bewaart door na een storing
---

## Nieuws
- Kies je een bestand dat te groot is om te versturen (meer dan 12 MB), dan zie je dat meteen. Eerst bleef het scherm laden.
- [plannen.inzien] Beregeningsplanner: valt de verbinding weg tijdens het opslaan en teken je door, dan bewaart de planner daarna gewoon verder. Je krijgt niet meer de vraag of iemand anders het plan heeft gewijzigd.

## Changelog
- `http.ts` refuses a form or JSON body above 12 MB before sending (same text as a 413): over HTTP/3 the browser never got the early 413 of nginx (Melding: TAK-0386).
- Planner: a save without an answer is remembered per plan; when the server turns out to have it, the next save continues from that revision (Melding: TAK-0384).
