---
titel: Snellere CI met merge queue en review-cache
---

## Changelog
CI: verplichte workflows draaien ook op `merge_group`; de Claude-reviews hergebruiken een eerder akkoord als de eigen diff van de PR (patch-id) gelijk blijft (`.github/scripts/review-cache.sh`). Alleen CI/documentatie, geen effect op de app.
