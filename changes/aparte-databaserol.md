---
titel: Aparte databaserol voor de draaiende app
---

## Changelog
- Aanvalsanalyse 1.50.4, AV-11: met `DATABASE_MIGRATE_URL(_FILE)` migreert de app bij de start als eigenaar van het schema op een eigen verbinding, die daarna sluit. Daarna draait alles met de rol uit `DATABASE_URL`. Die rol krijgt alleen SELECT/INSERT/UPDATE/DELETE en een policy `aquatech_runtime` (alles doorlaten voor systeemwerk); beperkte verzoeken blijven `SET ROLE aquatech_app` doen. Een SQL-injectie kan zo geen tabellen, policies of rollen meer wijzigen en `RESET ROLE` geeft nooit meer eigenaarsrechten (`openPgAsRuntime`, `grantRuntime` in pgdb.js).
- Zonder migratie-URL verandert er niets: `DATABASE_URL` blijft de eigenaar. `backup.js restore-into` en `noodherstel` verbinden altijd als eigenaar (`openDatabase(env, { owner: true })`), want ze legen de tabellen met TRUNCATE.
- Test: `test/runtime-role.test.js`.
