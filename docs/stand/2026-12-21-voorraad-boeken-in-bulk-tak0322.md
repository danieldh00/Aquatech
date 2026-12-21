# Voorraad boeken in bulk (TAK-0322)

1. **Wat er staat:** pagina Artikelen > Voorraad > Voorraad boeken (ontvangst, afboeken met reden, telling voor veel artikelen per categorie, leverancier of selectie uit de artikellijst), Excel downloaden en weer inlezen (ook Fabrikantcode, Minimum, Maximum voorraad, Bestellen per), en een categorie/leverancier-filter in "Nieuwe telling" (tussentelling).
2. **Wat nog niet:** EAN scannen op de pagina en een concept bewaren (nice to have); de categorie/leverancier van een telling wordt niet op de telling zelf getoond.
3. **Keuzes van de bouwer:** geen aparte tabel of migratie: dezelfde `StockLedger::bookFor` als "Mutatie boeken". Fabrikantcode en Bestellen per horen bij de leverancierregel (voorkeur, anders eerste; of die uit de kolom Leverancier). Een prijs bij afboeken wordt genegeerd. Een jaartelling blijft altijd alle artikelen. Scherm: optie 1 uit de melding (door de eigenaar goedgekeurd).
4. **Handwerk voor de eigenaar:** geen.
