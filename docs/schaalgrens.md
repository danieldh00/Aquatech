# Scale limit: one server, one container (H-21)

AquaTech Hub deliberately runs as one container on one VM (2 vCPU, 6 GB). That is acceptable for own use and a small number of organisations. This document records when that changes.

## What lives in the process memory
Limits (`createRateLimiter`, login delay), the catalogue and image caches, background jobs and their state (bulk AI, Past bij) and daily counters for AI caps. Sessions, settings and data are already in the database.

## Limit at which this changes
- more than 20 active organisations, or
- an agreed availability that does not allow the outage of one VM, or
- the load measurement (`tools/load-measure.js --schaal groot`, results in `doorlichting/lastmeting-*`) shows that the main thread waits longer than agreed.

## Steps for a second instance
1. Limits and daily counters to the database (or a shared store).
2. Background jobs (`runMaintenance`, maintenance, monitoring, job recovery) behind an advisory lock so one process runs them.
3. Cache invalidation (catalogue, images) through a version marker in the database.
4. Rollout without maintenance mode for the other instance (rolling), with `lock_timeout` in migrations.
5. A trial run of the load measurement with two instances before the switch.

None of this is built now.

## New stack (Laravel, live since 2026-12-14)
The same limit, other parts: the new stack runs as separate containers (`app` with php-fpm, `queue`, `scheduler`, `web`, `ssr`) on the same VM. What applies:
- **Memory:** php-fpm has 6 workers (`ops/docker/app/fpm.conf`) in a container of 512 MB; more concurrent requests first need a higher `mem_limit`.
- **One scheduler:** `scheduler` runs once. A second instance is only allowed with `onOneServer()` and a shared cache (the database cache exists already); without that every scheduled task starts twice.
- **Queue:** the database queue (ADR 0019) has two workers (`database` and `database_long`, TAK-0190), each with at most 224M PHP memory (`entrypoint.sh`) in a container of 512 MB (TAK-0305), so one heavy job fails on its own instead of the kernel killing both workers. Jobs without `timeout`, `failed()` or `ShouldBeUnique` remain a point of attention.
- **Cache and limits:** are in the database (not in process memory), so a second `app` container can share the same limits.
- **Limit:** more than 20 active organisations, an availability requirement one VM cannot meet, or a load measurement where requests queue at php-fpm (`/fpm-ping`, Bewaking).
None of this is built now.

Memory budget of the production stack on apps01 (6 GB VM, `mem_limit` from `ops/compose.yaml`, TAK-0305): app 512 MB, queue 512 MB, scheduler 256 MB, ssr 128 MB, web 128 MB, uitgang 64 MB, hub-edge 32 MB = 1632 MB at most (during an update a second app, ssr, web and uitgang: 832 MB at most, 140 MB measured when quiet, ADR 0190; migrate 256 MB runs only at an update). PostgreSQL 17 runs outside these limits on the same VM.
