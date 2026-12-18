# Proxyheaders en CORS
The API trusts only the client address and the scheme from the web container; links always use the request's own host. Only the AI connection answers other origins.
Where: backend/app/Providers/AppServiceProvider.php (TrustProxies), backend/config/cors.php, ops/docker/web/nginx.conf ($forwarded_host), ops/docker/web/old-app.conf, backend/tests/Feature/Fundament/TrustedProxiesTest.php, backend/tests/Feature/Fundament/CorsTest.php
ADR: 0157
