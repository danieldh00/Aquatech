# Schaalgrens: één server, één container (H-21)

AquaTech Hub draait bewust als één container op één VM (2 vCPU, 6 GB). Dat is acceptabel voor eigen gebruik en een klein aantal organisaties. Dit document legt vast wanneer dat verandert.

## Wat in het geheugen van het proces zit
Limieten (`createRateLimiter`, loginvertraging), de catalogus- en afbeeldingscaches, achtergrondtaken en hun stand (bulk-AI, Past bij) en dagtellers voor AI-plafonds. Sessies, instellingen en gegevens staan al in de database.

## Grens waarop dit verandert
- meer dan 20 actieve organisaties, of
- een afgesproken beschikbaarheid die een storing van één VM niet toestaat, of
- uit de lastmeting (`tools/load-measure.js --schaal groot`, resultaten in `doorlichting/lastmeting-*`) blijkt dat de hoofdthread langer dan afgesproken wacht.

## Stappen voor een tweede instantie
1. Limieten en dagtellers naar de database (of een gedeelde opslag).
2. Achtergrondtaken (`runMaintenance`, onderhoud, bewaking, herstel van taken) achter een advisory lock zodat één proces ze draait.
3. Cachevervalling (catalogus, afbeeldingen) via een versiemarkering in de database.
4. Uitrol zonder onderhoudsmodus voor de andere instantie (rollend), met `lock_timeout` in migraties.
5. Proefrun van de lastmeting met twee instanties vóór de omschakeling.

Niets hiervan wordt nu gebouwd.
