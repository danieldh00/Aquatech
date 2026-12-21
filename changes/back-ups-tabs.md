---
titel: Back-ups overzichtelijker met tabs
---

## Nieuws
- [beheer] De pagina Back-ups is nu verdeeld in vier tabs: Overzicht (status, schema en back-ups op de server), Terugzetten (alles of losse records, uploaden, van Google Drive), Hersteltest en Google Drive (verbinding, instellingen, controle van de kopie). Zo hoef je niet meer door één lange pagina te scrollen.

## Changelog
- Melding: TAK-0316 (vervolg). `BackupsView.vue` toont de onderdelen in tabs; de open tab volgt de hash in het adres (`#terugzetten`, `#hersteltest`, `#drive`), dus `/beheer/systeem/back-ups#drive` en de terugkeer van Google openen de Drive-tab. Geen backendwijziging.
