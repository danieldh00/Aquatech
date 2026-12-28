---
titel: De planner werkt nu goed op de telefoon
bump: minor
---

## Nieuws
- [plannen.inzien, webshop.inzien] Een bezoeker zonder account maakt op zijn telefoon in drie stappen een beregeningsplan met prijs: maten van de tuin, water uit de kraan, plan. Zelf tekenen of een foto gebruiken kan ook.
- [plannen.inzien] Het tekenscherm op de telefoon heeft meer ruimte: de knoppen staan niet meer over de stappen heen en na elk getekend vlak komt het paneel terug.

## Changelog
Melding: TAK-0550.
- Bezoekers op een scherm tot 760 px krijgen de stappen uit `frontend/src/planner/guest/` (Vue, los geladen): vorm en maten, emmertest, plan met prijs, bestellen of offerte aanvragen. De antwoorden blijven in de browser bewaard en de terugknop van de telefoon gaat één stap terug.
- `designGarden` in de planner maakt van de vlakken en het debiet in één keer een compleet ontwerp met de bestaande rekenregels.
- "Zelf aanpassen" opent het tekenscherm met een kleine bovenbalk, een groter tekenvlak en één paneel met knoppen per soort vlak.
- Opgelost op de telefoon: de tekenbalk viel buiten beeld, meldingen en de legenda lagen over de knoppen, de kaart van een vlak bedekte "Vorige" en "Volgende", de rondleiding startte vanzelf, de hint liep van het scherm en met de webshop aan viel de menuknop voor medewerkers buiten beeld.
- Bezoekers zien geen teksten voor medewerkers meer in de stuklijst en hebben in het menu een weg terug naar de webshop. "1 zone" staat in het enkelvoud.
- Meer contrast in de grijze en oranje teksten van de planner.
