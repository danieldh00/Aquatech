---
titel: WordPress-shop: statusmonitor die ook de mail controleert
---
## Changelog
- WordPress-shop: `/health` en `/health/logs` voor de statusmonitor, met een geheim token en buiten WordPress om. Controleert database, homepagina, achtergrondtaken, back-up en schijf. (Melding: TAK-0604)
- WordPress-shop: de monitor meldt ook een geweigerde inlog bij de maildienst, mails die niet verstuurd konden worden en mails die terugkwamen. (Melding: TAK-0604)
- Servertaak 0024 maakt het token bij de eerste keer `--installeren`; een nieuw token komt met `--status-token`. (Melding: TAK-0604)
