# Stand 2026-12-17: edge with maintenance page (no 502 during updates)
ADR 0155

Done: service `hub-edge` (tunnel origin, alias `hub-web`) in front of `web` (now `hub-origin`); maintenance page 503 + Retry-After + noindex, JSON for API calls; compose.proef.yaml follows; smoke test and compose-namen test cover it. nginx config tried locally against a fake origin (down, JSON, up).

Not yet: start-first swap of `app`/`web` (separate step if the page appears too often); the smoke test only runs in CI.

Choices: separate stable edge container instead of nginx error pages inside `web`, because `web` is the container that disappears.

Owner: nothing to do on the server or in Cloudflare. The first update after the merge can still show one 502 (web is recreated once).
