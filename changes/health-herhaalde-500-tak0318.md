---
titel: Statusmonitor meldt alleen herhaalde serverfouten
---

## Nieuws
- [beheer] De statusmonitor van het dashboard krijgt een melding als dezelfde serverfout binnen 10 minuten 5 keer of vaker optreedt. Een losse fout blijft stil.

## Changelog
- Health log (Melding: TAK-0318): the same unhandled exception stored at `error` 5 times within 10 minutes adds one `critical` entry (fingerprint `http.500.<exception fingerprint>`, context `count` and `window_minutes`), at most one per kind per window. One-off errors stay at `error`; contract v1 and the default `min_level` (critical) are unchanged.
