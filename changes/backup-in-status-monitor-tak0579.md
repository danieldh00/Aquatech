---
titel: Back-up zichtbaar in de statusmonitor
---

## Changelog
- `/health` geeft twee controles erbij: `back-up` (de laatste back-up op de server) en `back-up-kopie` (de kopie op de Proxmox en op Google Drive), met de grenzen van Bewaking en het laatste moment. Zonder geslaagde kopie is `back-up-kopie` nooit ok (Melding: TAK-0579).
