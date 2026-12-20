---
titel: Veiliger PDF's in de webshop en betere serverbewaking
---

## Nieuws
- [voorraad] Een PDF die je bij een artikel op "in de webshop" zet, wordt eerst opnieuw opgebouwd uit alleen de pagina's. Links, formulieren en verborgen onderdelen gaan er zo uit. Lukt dat niet, dan blijft de PDF privé en zie je waarom.
- [beheer] Bewaking meldt het als een onderdeel van de server (bijvoorbeeld de app of de wachtrij) opnieuw is opgestart, en geeft een fout als dat kwam doordat het geheugen vol was.
- [beheer] Updates vragen nu minstens 8 GB vrije schijfruimte in plaats van 20% van de schijf. Beheer > Systeem > Updates toont ook het aantal GB vrij.

## Changelog
- Melding: TAK-0311 (go-live audit S-06, T-01, T-07, T-09, N-08).
- S-06: `ArticleMedia::setPublic` rebuilds a PDF with `PdfRebuild` (max 10 MB, 200 pages) before it goes public and stores the rebuilt bytes; unusable PDF = 422 on `public`, stays private.
- T-07: the `bewaking` schedule is defined first in routes/console.php (ScheduleOrderTest).
- T-01: `require_disk` (ops/servertaken/lib.sh) needs `REQUIRE_DISK_MIN_GB` (default 8) GB free instead of 20%; status.json carries `diskFreeGb` (API `disk_free_gb`); Bewaking `schijf` errors below 8 GB and warns below 12 GB. Host task 037 puts the new lib.sh on the server.
- T-09: status.json carries `containers` (restart count + OOMKilled per compose service, lib.sh `container_health_json`); new Bewaking check `containers` alerts on a restart since the previous round (error on OOM).
- N-08: npm `overrides` for js-beautify (editorconfig 4.0.3, glob 15.0.9): `npm audit` clean (dev only).
