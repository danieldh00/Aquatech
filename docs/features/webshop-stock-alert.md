# Voorraadmelding
Visitors ask to be mailed when an out-of-stock article is back.
Where: backend/app/Domains/Webshop/StockAlerts/, backend/routes/console.php
ADR: 0139
Shop in API mode (TAK-0130): sign-ups, search misses and funnel steps are stored by the shop in Laravel (the old Node shop that posted them to /api/shop/stock-alerts|search-misses|events is gone, TAK-0201).
Not offered for a phased-out article ("Uitlopend", TAK-0589): it is not bought again.
