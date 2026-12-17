# ADR 0155: Edge in front of web, maintenance page instead of 502

**Status:** accepted · **Date:** 2026-12-17 · **Extends:** ADR 0059 (egress), ADR 0147 (updates from the app)

## Context
Every update (timer every 15 min, servertaak 0002) runs `docker compose up -d --wait`. That recreates `web` (new image
digest), `app`, `queue`, `scheduler` and `ssr`. The Cloudflare Tunnel pointed at `web` (alias `hub-web`), so for the seconds
that container did not exist the tunnel had no origin and Cloudflare showed a 502 to visitors (Daniël 2026-12-17).

## Decision
- **New service `hub-edge`** (compose.yaml): a plain nginx reverse proxy that is the tunnel's origin (alias `hub-web`,
  :8080, so the tunnel configuration does not change). `web` is now only reachable as `hub-origin` inside the stack
  network. The edge uses its own pinned nginx image and gets its config through compose `configs`
  (`ops/docker/edge/`), so a release, which changes the `web` and `app` images, never recreates it. It has no
  `depends_on`: it starts and stays up whatever `web` does.
- **Maintenance answer.** When `web` answers 502/504 or cannot be reached, the edge answers **503** with
  `Retry-After: 30`, `Cache-Control: no-store`, `X-Robots-Tag: noindex` and a branded page (house colours, refreshes
  every 15 s). Calls to `/api/`, `/sanctum/`, `/oauth/`, `/mcp` and anything with `Accept: application/json` get the same
  503 as JSON (`{"message":…,"maintenance":true}`). Only 502/504 are replaced: the 503 the app produces on purpose (`maintenance`, `captcha_unavailable`) pass through unchanged. Never a 200, so search engines and Cloudflare do not keep it.
- **Transparent otherwise.** The edge adds, removes and rewrites no header except `Host`, does not buffer or compress,
  and has no body limit (same rules as `web`'s `old-app.conf`). `web` still derives the client address from
  `Cf-Connecting-Ip`. The edge resolves `hub-origin` per request (2 s), so it follows `web` to its new address.
- **Test stack:** `hub-edge` takes over the tunnel alias `hub-proef-web`; `web` stays inside the stack.
- `ops/smoke-test.sh` stops `web` and checks the 503 page (HTML and JSON), the headers, the edge's own health and the
  recovery. `compose-namen.test.sh` guards the aliases.

## Consequences
- Visitors see a maintenance page for the window in which `web` is gone (seconds) instead of Cloudflare's 502. SPA files
  are served by `web` itself, shop pages fall back to the old storefront when PHP-FPM is down, so in practice only API
  calls see the 503 while `app` restarts.
- The window itself is not gone. A start-first swap (new `app`/`web` healthy before the old one stops) needs a second
  copy of each service behind the edge and is a separate step if the page turns out to appear too often.
- **First rollout:** the release that adds `hub-edge` also recreates `web` once (its alias changes), so that one update can
  still show a 502. After it, `hub-edge` is never touched by an update.
- A 504 that `web` itself produces (FastCGI read timeout on a very slow request) is also replaced, because Docker's DNS gives the edge a 504 for a stopped `web` and the two cannot be told apart. A client that retries a POST after such a timeout can double-submit; the old behaviour (a bare 504) had the same risk.
- The edge logs errors only at `crit`: nginx puts the full request line (with `?k=` guest-order tokens) in every upstream error line, which happens exactly while `web` is down. The 5xx access log without query string remains.
- Changing `ops/docker/edge/*` recreates `hub-edge` on the next update (a few seconds without origin): keep those files stable.
- No servertaak: the edge starts with the normal update (0002). The Cloudflare tunnel stays on `http://hub-web:8080`.
