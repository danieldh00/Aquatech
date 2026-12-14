# Cutover routing (2026-12-14)

- Done: every SPA screen path in `ops/docker/web/spa-routes.conf` (incl. `/app/` and `/app/login`); nginx hands the
  old app's MCP/OAuth addresses to Laravel (`$laravel_uri`), redirects renamed module addresses, serves a retiring
  `/app/sw.js`; SPA redirects old `?id=` links. Smoke test covers it. Tested locally with nginx 1.24, a fake old app
  and a fake FastCGI peer (routing, rewrites, redirects).
- Stays with the old app: `/app/beheer/` (old Beheer page incl. Systeem > Updates), `/app/api/`, its files, the shop.
- Applies to the test environment too (same image): what Daniël tests there is the post-cutover routing.
