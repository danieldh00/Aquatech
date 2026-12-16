# Voorraadmelding
Visitors ask to be mailed when an out-of-stock article is back.
Where: backend/app/Domains/Webshop/StockAlerts/, backend/routes/console.php
ADR: 0139
Shop in API mode (TAK-0130): the Node shop sends sign-ups, search misses and funnel steps to POST /api/shop/stock-alerts|search-misses|events (hub/backend/src/webshop/storefront-api-insights.js), not to the old database.
