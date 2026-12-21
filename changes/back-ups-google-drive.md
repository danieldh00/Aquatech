---
titel: Google Drive-kopie nu onder Back-ups
---

## Nieuws
- [beheer] Alles rond back-ups staat nu op één plek: Beheer > Systeem > Back-ups. De Google Drive-verbinding, de instellingen, wat er op Drive staat en het logboek zitten onderaan die pagina. Het aparte scherm onder Koppelingen en het menu-item "Back-ups naar Google Drive" zijn vervallen. Er gaat niets verloren: bestaande instellingen en de verbinding blijven werken.

## Changelog
- Melding: TAK-0316. De Google Drive-verbinding en -instellingen zijn verplaatst van Beheer > Koppelingen naar Beheer > Systeem > Back-ups (component `DriveSection.vue`, sectie `#drive`). Menu-item en route `google-drive` vervallen, `/beheer/koppelingen/google-drive` stuurt door. Het terugkeeradres `/beheer/koppelingen/google-drive/terug` blijft ongewijzigd. Geen backendwijziging.
