# Ontvangen zonder inkooporder, vracht per regel (TAK-0093, uit TAK-0020)

1. **Wat er staat:** In Orderpick > Ontvangen de knop "Ontvangen zonder inkooporder": leverancier kiezen, optioneel pakbonreferentie, artikelen scannen of typen (EAN of code), aantallen, boeken. Dat is de bestaande "direct ontvangen" (`createReceived`, origin `ontvangst`, alles-of-niets); prijs valt terug op leverancier- of artikelprijs en wordt niet getoond of gevraagd. Rechten: `orderpick` + modules `orderpick`/`ontvangst`, audit `orderpick.goods_received` met `direct`. Op een ontvangen inkooporder tonen de regels nu vracht en kostprijs per eenheid incl. vracht (uit de ontvangstlagen).
2. **Wat nog niet:** pakbon-PDF van de ontvangst, vracht invoeren in de app zelf (dat blijft onder Inkoop op de bon), nieuw artikel aanmaken tijdens het scannen.
3. **Keuzes van de bouwer:** geen prijsinvoer voor de picker; onbekend of niet-voorraadhoudend artikel wordt geweigerd bij scan. Een artikelgroep kan niet ontvangen worden (alleen subartikelen).
4. **Handwerk voor de eigenaar:** geen.
