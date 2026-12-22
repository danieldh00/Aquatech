# Offerte Handel en Installatie
A quote is Handel (articles only, becomes a sales order) or Installatie (posts with material and work, becomes a work order). The app calculates installation time, labour, travel and the crew, and takes the material of an irrigation plan over.
Where: frontend/src/views/offertes/ (QuotePostCard, QuotePartRow, InstallatiesjablonenView), frontend/src/api/quote-installation.ts, frontend/src/views/koppelingen/ReistijdView.vue, backend/app/Domains/Quotes/Installation/, backend/app/Domains/Quotes/QuoteFromPlan.php
ADR: 0172

- Kind (Melding: TAK-0360): the default is on the customer card; the surcharge of Prijsafspraken counts on Installatie only; own intro, terms and mail text per kind. Column and filter Soort on Offertes, Verkooporders, Werkorders and Facturen (`DocumentKind`); revenue and margin per kind in the KPI's and in the Excel of Resultaat per project.
- Posts (Melding: TAK-0361): the customer sees one line with one amount. Parts, situation and notes are for our own people and never on the PDF, public quote, invoice, portal or the printed werkbon. Templates: Beheer > Installatiesjablonen. A quote template (Sjabloon) never holds posts.
- Labour (Melding: TAK-0362): installation time per article, article group or category; no time counts as missing. Rate and correction per quote.
- Travel (Melding: TAK-0364): kilometres and minutes through openrouteservice (Beheer > Koppelingen > Reistijd en afstand, own key) or typed; spread over the lines, a separate line or not charged. Only the two addresses go out.
- Crew (Melding: TAK-0365): changes days, cost and margin, never the price; only with the right Nacalculatie (Beheerder).
- Plan (Melding: TAK-0366): material and work wait in "Nog in te delen", outside the total, until placed in a post. "Bijwerken uit plan" shows and takes over only what changed. The customer sees the drawing after acceptance. Work whose articles all have an installation time is left out; with a time on only some, that time comes off the row and a warning names it.
