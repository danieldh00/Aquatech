---
titel: Een onderdeel van een samengesteld product kan niet meer tussendoor in het archief komen
---

## Changelog
Archiving and un-archiving articles (article screen, bulk actions, vanished articles of a price list) check and write under
`Compositions::lock()`, so an active composed article never gets an archived part when a composition is saved at the same moment.
Melding: TAK-0455.
