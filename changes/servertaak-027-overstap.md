---
titel: Servertaak voor de overstap naar de nieuwe app
---

## Changelog
- Servertaak `027-overstap-nieuwe-app`: maakt de stack `hub-prod` naast de oude app op de bestaande PostgreSQL (`DB_MODE=bestaand`, `DB_HOST=aquatech-postgres`, databasenetwerk en tunnelnetwerk zelf gedetecteerd, `IMAGE_CHANNEL=master`) en draait daarna `ops/servertaken/0004-overstap.sh hub-prod`. De oude app blijft als terugval.
- `0004-overstap.sh` zet na de overstap `hub-prod-bijwerken.timer` aan (0002 elk kwartier, zoals de oude app zichzelf bijwerkt); `--terugval` zet hem uit. Taak 027 draait daarna `0005 hub-prod --installeren`.
