---
titel: Terugzetten uit een back-up: geen gearchiveerd onderdeel in een samengesteld product
---

## Nieuws
- [beheer] Zet je één artikel terug uit een back-up, dan zegt het scherm het nu als een samengesteld product daardoor een gearchiveerd onderdeel zou krijgen. Er verandert dan niets.

## Changelog
`RecordRestore::checkComposition` also refuses a restore that leaves an active composed article with an archived part: the
composed article itself (`Compositions::restoreProblems`) or a part that comes back as archived (`usedIn`).
Melding: TAK-0454.
