# Logboek: verwachte weigeringen en 401 zijn geen fouten

1. **Wat er staat:** `*Refused`/`*Conflict` met status onder 500 (bv. ShipmentRefused, CountConflict) worden niet meer als Fout gelogd (`AppLog::isExpectedRefusal`, `dontReportWhen`). Een niet-ingelogd verzoek geeft altijd een JSON 401 (`render` voor AuthenticationException), geen `RouteNotFoundException: Route [login] not defined`.
2. **Wat nog niet:** UniqueConstraintViolationException (SQLSTATE 23505, foutcode e9fab807) is niet te herleiden zonder het veld `pad` van die logregel.
3. **Keuzes van de bouwer:** een weigering met status 500 of hoger (bv. label_failed 502) blijft wel een Fout.
4. **Handwerk voor de eigenaar:** het `pad` van foutcode e9fab807 doorgeven.
