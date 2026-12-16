# Keuzelijst Verpakking ontbreekt in de webshop (Melding: TAK-0135, deel 1)

1. **Wat er staat:** de shopcode voor de keuzelijst is getest en werkt (`shop-api-mode.test.js`); de keuzelijst verschijnt alleen als de catalogus-feed voor het artikel een actieve verpakking voor iedereen bevat. Live toont geen enkele kaart de lijst, dus de data in de feed ontbreekt of is niet actief/voor iedereen.
2. **Wat nu:** controle `webshop-verpakkingen` in Beheer > Systeem > Bewaking noemt de artikelcodes met verpakkingen waarvan er geen enkele actief en voor iedereen is.
3. **Wat nog niet:** de oorzaak voor ATN.PFW230V13A is niet vastgesteld zonder toegang tot de live data.
4. **Handwerk voor de eigenaar:** na de uitrol de uitkomst van de bewaking bekijken; staat ATN.PFW230V13A erin, dan Actief aanvinken en Voor wie = iedereen.
