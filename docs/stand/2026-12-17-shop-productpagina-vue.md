# Stand 2026-12-17: shop product page in Vue (test)
Melding: TAK-0151 · ADR 0154

Done: Vue product page on `/test/product/...` (components in `frontend/src/shop/`), Laravel route + Inertia SSR, SSR container, internal view-model address, servertaak 031, DOM equality test (6 variants). End to end locally: 0 differing pixels at 1440 and 375 px (product, packaging page, out of stock).

Open: after servertaak 031, check the test page on production; decide on the measurements whether `/product/` moves; then hydration/interactivity and a trimmed view model; fix the GA4 `subItem` option in both pages (see ADR).
