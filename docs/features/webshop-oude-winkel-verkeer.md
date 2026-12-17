# Bewaking: traffic to the old shop app

What: Beheer > Systeem > Bewaking has the check "Verkeer naar de oude winkel-app" (`oude-winkel-verkeer`, every 15 minutes). It counts the requests that still reached the old Node storefront in the last 24 hours and shows the last five addresses (path only, Europe/Amsterdam time). None = ok with an information line; one or more = a warning. Melding: TAK-0183.

Where: nginx mirrors every request of `@old_shop` (the X-Accel-Redirect hand-over of an emergency switch or the staff preview) and of the internal view models on :8082 (`/__shop-vm/`) to `/__old_shop_seen` (`ops/docker/web/nginx.conf`, `mirror_request_body off`). Laravel counts it in `OldShopSeenController` + `OldShopTraffic` (per hour in the cache store, only with the FastCGI parameter `SHOP_OLD_APP_HIT`, which a visitor cannot set); the check is `MonitoringChecks::oldShopTraffic`.

Why: the goal is zero traffic to the old shop app; only the emergency switches (shopVue*, "Paginagegevens uit de nieuwe app" off) and `?voorbeeld=1` still use it. It replaces the check "Snelheid webshop: oude en nieuwe pagina" (`shop-ssr-snelheid`), which compared old and new pages and has no old page left to time.

Test: `backend/tests/Feature/Domains/Webshop/OldShopTrafficTest.php`; the smoke test (`ops/smoke-test.sh`) proves the mirror counts.
