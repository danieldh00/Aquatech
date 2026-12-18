---
titel: Invoerregels van 31 schermen staan in eigen FormRequests
---

## Changelog
Opruiming zonder gedragsverandering (TAK-0193): de inline `$request->validate([...])` van 31 controllers is verplaatst naar een eigen FormRequest naast de controller (zelfde regels, zelfde 422-antwoorden). De baseline van `ConventionsTest` is korter geworden. Overgeslagen met reden: controllers met dynamische regels, meerdere validaties of een check vóór de validatie (andere volgorde van 403 en 422).
