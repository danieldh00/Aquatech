# Afhankelijkheden: vervangingsplan (H-20)

| Pakket | Situatie | Plan |
|---|---|---|
| Express 4 | ondersteund, maar loopt uiteindelijk af | Express 5 plannen na de typecontrole-uitrol; eigen PR met alle routes en de testsuite als vangnet. Geen haast. |
| pdf-lib | niet meer onderhouden | PDF-inspectie (`inspectSlip`) draait al alleen in een werkthread, dus een lek raakt de hoofdthread niet. Bij een vervanger: dezelfde functie, zelfde uitvoer. |
| PostgreSQL 17 | Renovate houdt hem onder 18 | zie `docs/postgres-versiewissel.md` |

Beveiligingsupdates: Renovate (`renovate.json`, wekelijkse groepen), `npm audit`, Trivy en gitleaks in CI. De Renovate-app moet in GitHub aanstaan; dat is een handmatige actie van de eigenaar.
