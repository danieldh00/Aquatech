# AquaTech Hub: project context

Product-specific knowledge. The general working method is in `docs/WERKWIJZE.md`; the technical working memory in `CLAUDE.md`.

## Goal and product
- Hosted multitenant SaaS for irrigation experts, ERP-like: dashboard with modules (the Beregeningsplanner is a module). Every tenant uses its own AI API key.
- Do not build: own bookkeeping, CRM or HR. Business logic lives in AquaTech Hub; n8n at most as optional glue.
- AI functions in the app never via a Claude subscription or setup token (ToS). In time, plans must also be generatable without AI.
- The new webshop is not live yet: noindex until go-live (after that the SEO settings in Beheer decide), no hidden text for bots. Do not promote pickup in Nunspeet; delivery leads.
- Making the repo and images private is on hold (ADR 0159); treat the repo as public.

## Business rules
- Price order: price factor article > preferred supplier > deepest category > default, then rounding. Business category discount comes on top; wholesale = highest of tier, customer and category (not summed); consumers never get category discount.
- A changed cost price (purchase plus inbound transport), factor setting, supplier or category never changes the sales price by itself: it gives a proposal with Overnemen/Negeren (Daniël 2026-12-17, Melding: TAK-0165). Only a direct choice on the article itself sets the price at once. Every change is in the audit log. Details: `docs/features/price-factor.md`.
- Backups are configurable and visible in the app, with an optional copy on Google Drive.
- Settings of an integration live in Beheer > Koppelingen, not in the module.

## Environments
| Address | Server, stack | Follows | What it is |
|---|---|---|---|
| aquatech.den-hollander.com | apps01, `hub-prod` | `develop` | test environment with test data; here testers approve meldingen |
| develop.aquatechshop.nl | VPS, `hub-test` | `master` | test stand: gets a release first |
| production address (only in Cloudflare and the project instructions) | VPS, `hub-prod` | `master` | the real Hub (ADR 0192) |
| aquatechservice.nl | VPS, `hub-prod` | `master` | the live website, from the Hub since 2027-01-02 (ADR 0196, `docs/features/website.md`) |
| aquatechshop.nl | VPS, `wpshop` | by hand | the live WordPress shop until the new webshop goes live (`docs/vps-wordpress-shop.md`) |

- The stack name `hub-prod` exists on both servers: on apps01 it is the test environment. Always name the server with it.
- The old containers of aquatechservice.nl still run as the way back; removing them (`docs/website-overzetten.md`, *After*) waits for Daniël's yes. Its old repository is no longer worked in.
- apps01 is a Proxmox VM (2 vCPU, 6 GB; host 16 GB RAM) behind a Cloudflare tunnel; the VPS has 8 GB. PostgreSQL 17.
- The admin works on Windows.
- House style AquaTech Service, Nunspeet: navy #1B3768, teal #37BAC8, green #1A9F5B.
