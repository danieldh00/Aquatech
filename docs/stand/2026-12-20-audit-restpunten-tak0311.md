# Audit leftovers S-06, T-01, T-07, T-09, N-08 (Melding: TAK-0311)

## What is there
- S-06: a PDF set to "in de webshop" is rebuilt from its pages only (`ArticleMedia::setPublic`, `PdfRebuild`); the rebuilt bytes replace the stored file. Unusable = 422, stays private.
- T-07: `bewaking` is the first schedule in routes/console.php (ScheduleOrderTest guards it).
- T-01: `require_disk` needs 8 GB free (`REQUIRE_DISK_MIN_GB`) instead of 20%; status.json `diskFreeGb`, Updates screen shows GB, Bewaking `schijf` error < 8 GB, warning < 12 GB.
- T-09: status.json `containers` (restart count + OOMKilled per compose service); Bewaking check `containers` alerts on a restart since the previous round (error on OOM).
- N-08: npm `overrides` for js-beautify (editorconfig 4, glob 15); `npm audit` reports 0.

## What not yet
- S-04 (AI specs as draft with an accept action): visual change, mockup options on the melding first; built in a later thread.
- S-05 (environment `release` for RELEASE_PUSH_TOKEN): workflow file, separate PR for the owner.
- PDFs that were already public keep their old file until switched off and on.
- FPM 6 workers x 256M stays above the 512m container limit (TAK-0192 reasoning: a request rarely needs more than ~64 MB); the new `containers` check now makes an OOM visible.
- Renovate is not set up (no third-party tooling without the owner's OK); advisories are fixed with npm overrides.

## Builder choices
- Absolute disk bound (8 GB) over a percentage: a pull plus a pre-update dump need a fixed amount of room.
- Restart detection compares with the previous round (cache), so an incident closes by itself after one quiet round.

## Manual work for the owner
- Run host task 037 (schijfgrens 8 GB) with the fixed servertaken command; restarts nothing.
- Status.json gets `diskFreeGb` and `containers` from the next update-timer run after 037 (until then the check `containers` is skipped).
