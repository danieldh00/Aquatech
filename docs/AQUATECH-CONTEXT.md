# AquaTech Hub: project context

Product-specific knowledge. The general working method is in `docs/WERKWIJZE.md`; the technical working memory in `CLAUDE.md`.

## Goal and product
- Hosted multitenant SaaS for irrigation experts, ERP-like: dashboard with modules (the Beregeningsplanner is a module). Every tenant uses its own AI API key.
- Do not build: own bookkeeping, CRM or HR. Business logic lives in AquaTech Hub; n8n at most as optional glue.
- AI functions in the app never via a Claude subscription (ToS). In time, plans must also be generatable without AI.
- Webshop not live yet: noindex until go-live, no hidden text for bots. Do not promote pickup in Nunspeet; delivery leads.
- Go-live on the VPS, which now follows `master`. Making the repo and images private is on hold (ADR 0159); treat the repo as public.
- PostgreSQL only; SQLite is no longer used, not even in tests.

## Business rules
- Price order: price factor article > preferred supplier > deepest category > default, then rounding. Business category discount comes on top; wholesale = highest of tier, customer and category (not summed); consumers never get category discount.
- The sales price follows the factor automatically: a new purchase price or a changed factor corrects it immediately, without approval (Daniël 2026-11-19); every change is in the audit log with old, new and source.
- Backups are configurable and visible in the app, with an optional copy on Google Drive.

## Environment
- Repo `danieldh00/Aquatech`, application in `backend/` + `frontend/`; shop at `/`, app at `/app/`.
- apps01 is the test environment: follows `develop`, with test data. The VPS follows `master` and becomes production (ADR 0167).
- Docker and Cloudflare tunnel on apps01 (Proxmox VM, 2 vCPU and 6 GB; host 16 GB RAM). `images.yml` builds to GHCR; the update timer pulls every quarter hour (`/opt/aquatech-hub/hub-prod`). PostgreSQL 17 with daily backups.
- Server tasks: see AGENTS.md; the fixed command runs on the PVE host with `APPS01_SSH=daniel@apps01` + sudo.
- The admin works on Windows.
- House style AquaTech Service, Nunspeet: navy #1B3768, teal #37BAC8, green #1A9F5B.

## Project-specific working agreements
- The server-task list lives in `deploy/apps01/pve/servertaken.sh`; the old database schema `aquatech` is dropped after a final dump by servertaak 0014 (Melding: TAK-0205).
- Migrations: `backend/database/migrations/`, next free number on `develop` (skill `/nieuwe-migratie`).
- Every PR that changes the app gets a fragment `changes/<name>.md` (`CLAUDE.md`, *Release notes and version*).
- Reviews: the required checks are *Claude code review* and *Claude security review*; CodeRabbit is disabled.
