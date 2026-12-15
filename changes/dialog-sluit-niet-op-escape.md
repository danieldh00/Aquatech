---
titel: Dialogen sluiten niet meer per ongeluk
---

## Nieuws
- Een venster zoals Nieuw artikel sluit niet meer door Escape of een muisklik naast het venster, zodat ingevulde gegevens niet verloren gaan.

## Changelog
`UiDialog` (frontend/) negeert Escape (`cancel` wordt geblokkeerd) en backdrop-kliks, ook een tekstselectie die op de backdrop eindigt. Alleen de eigen knoppen sluiten het venster. Test in `UiDialog.spec.ts`.
