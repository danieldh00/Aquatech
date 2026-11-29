---
titel: De offline wachtrij toont een leesbare foutmelding
---

## Nieuws
- Een offline verstuurde wijziging die de server weigert, toont een melding in gewone taal in plaats van "HTTP 500". [offline]

## Changelog
- `sw.js` bewaart bij een afgewezen wachtrij-item de status; `offline.js` toont `item.error` of `AquatechCommon.statusMessage(status)`. De test op `HTTP ${status}` loopt nu ook over `sw.js` (FU-42).
