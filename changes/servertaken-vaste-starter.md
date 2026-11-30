---
titel: Servertaken draaien niet meer op de Proxmox-host
---

## Nieuws
- [beheer] Het vaste commando voor de servertaken installeert eenmalig een starter op de Proxmox-host. De taken zelf draaien daarna alleen nog op de app-server, nooit op de host. Nieuwe servertaak: .env alleen leesbaar voor root en de handtekening van het image verplicht.

## Changelog
Aanvalsanalyse 1.50.4, AV-04 en AV-10 (deel AV-03): `HOST_COMMAND` (platform/host-tasks.js) start voortaan `/usr/local/sbin/aquatech-servertaken` (nieuw: `deploy/apps01/pve/aquatech-servertaken.sh`) en installeert die eenmalig als hij ontbreekt. De starter haalt `servertaken.sh` op de nieuwste master-commit op, voert het alleen via ssh op apps01 uit (`sudo -n env SERVERTAKEN_REMOTE=1 … bash -s`) en nooit lokaal; een kwaadaardige commit op master geeft zo geen root meer op de hypervisor. Servertaak `019-geheimen-en-handtekening-afschermen`: `.env` (tunneltoken) 0600 root en `IMAGE_SIGNATURE=required` (vereist cosign, taak 011). Tests in `test/host-tasks.test.js`.

Vangnet voor de klantrol (AV-02): `test/klant-routes.test.js` roept elke /api-route aan als ingelogde klant en eist dat alleen een vaste lijst routes verder komt dan 401/403/404/405/409/429; een route die per ongeluk voor klanten openstaat laat de test falen.
