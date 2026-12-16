# Bron en offertenummer bij bestellingen (Melding: TAK-0040, deel 1)

1. **Wat er staat:** kolom en filter Bron in Verkoop > Bestellingen (migratie 0490, `web_orders.source`); een bestelling uit een offerte krijgt `offerte` (`QuoteOrderPlacer`). Zoeken op offertenummer via de bestaande zoekbalk.
2. **Wat al bestond:** handmatig omzetten van een geaccepteerde offerte naar een bestelling (`QuoteOrderPlacer`, één bestelling per offerte, geheel).
3. **Wat nog niet:** "+ Nieuwe bestelling" (concept, klantprijzen, bevestigen), VO-nummerreeks (nu WEB-jaar-nnnn), deelomzetting, automatisch aanmaken bij online akkoord met werkorder-concept en één gecombineerde mail, links offerte-order in beide richtingen.
4. **Keuzes van de bouwer:** `web_orders` hergebruikt (geen tweede ordertabel); bron als kolom met check-constraint.
5. **Handwerk voor de eigenaar:** geen.
