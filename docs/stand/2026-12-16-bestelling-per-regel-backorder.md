# Per regel leveren met reden in het bestelscherm (Melding: TAK-0085)

1. **Wat er staat:** in Verkoop > Bestellingen > bestelling heeft elke open regel "Te leveren nu" (standaard wat leverbaar is). Minder dan de rest vraagt een reden: onvoldoende voorraad, of (met recht Voorraad) "voorraad klopte niet" met de werkelijke voorraad; de voorraad wordt dan eerst gecorrigeerd. Dezelfde pick-aanroep als in de orderpick-app, dus één verzendroute. Onder de regels staat de backordergeschiedenis; staat Deellevering toestaan uit, dan waarschuwt het scherm en kan alleen compleet worden verzonden.
2. **Wat nog niet:** niets; de backend had dit al voor de picker-app (TAK-0023).
3. **Keuzes van de bouwer:** alleen frontend, nieuw onderdeel `OrderShipLines.vue` in plaats van de knop "Alles wat leverbaar is verzenden". Een regel met 0 leverbaar staat ook in de lijst en kan met reden op backorder blijven.
4. **Handwerk voor de eigenaar:** geen.
