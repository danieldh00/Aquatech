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

## Nieuwe stack (Laravel, sinds 2026-12-14 live)
Dezelfde grens, andere onderdelen: de nieuwe stack draait als aparte containers (`app` met php-fpm, `queue`, `scheduler`, `web`, `ssr`) op dezelfde VM. Wat geldt:
- **Geheugen:** php-fpm heeft 6 werkers (`ops/docker/app/fpm.conf`) in een container van 512 MB; meer gelijktijdige verzoeken vraagt eerst meer `mem_limit`.
- **Eén planner:** `scheduler` draait één keer. Een tweede instantie mag alleen met `onOneServer()` en een gedeelde cache (database-cache is er al); zonder dat start elke geplande taak dubbel.
- **Queue:** de database-queue (ADR 0019) heeft één worker; taken zonder `timeout`, `failed()` of `ShouldBeUnique` blijven een aandachtspunt (TAK-0190).
- **Cache en limieten:** staan in de database (geen geheugen van het proces), dus een tweede `app`-container kan dezelfde limieten delen.
- **Grens:** meer dan 20 actieve organisaties, een beschikbaarheidseis die één VM niet haalt, of een lastmeting waarbij verzoeken in de wachtrij van php-fpm staan (`/fpm-ping`, Bewaking).
Niets hiervan wordt nu gebouwd.
