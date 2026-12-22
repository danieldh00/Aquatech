---
titel: Back-upscherm klopt op elke server
---

## Nieuws
- [beheer] Beheer > Systeem > Back-ups: een lange bestandsnaam valt niet meer buiten het vak. Het scherm vertelt nu hoe de back-ups op jouw server echt werken en toont geen instellingen die daar niets doen.
- [beheer] Is Google Drive niet gekoppeld, dan zegt het scherm dat er geen kopie wordt gemaakt en hoeveel bestanden nog wachten.
- [beheer] Beheer > Systeem > Updates: op een losse server zie je welke servertaken klaar en open zijn, met één vast commando.

## Changelog
- Back-ups overview: `host.wal` for a server with a WAL archive, own explanation in the schedule and restore-test cards, long file names wrap, no "Laatst gelukt" without a Drive connection (Melding: TAK-0346).
- Servertaak 0010: with `KEEP_HUB_DUMPS` below 3 only dumps on Google Drive (reported with their .hmac) are removed, otherwise the newest 3 stay (Melding: TAK-0335).
- `deploy/vps/servertaken.sh`: fixed command with numbered tasks and ledger for a stand-alone server; list in `backend/resources/servertaken/vps.txt`, shown in Updates.
- Servertaak 0015 installs git and openssl; 0021 `--sleutel-zetten` stores the key in the stack's own backup directory; 0022 names servertaak 0011 when an image cannot be pulled.
- Expired rate-limit cache files are removed every hour.
