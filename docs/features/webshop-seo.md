# Zoekmachines
Admins control indexing, robots, sitemap, product feed and the Google Analytics and cookie settings of the shop.
Where: frontend/src/views/webshop/ZoekmachinesView.vue, backend/app/Domains/Webshop/SeoSettings.php, backend/app/Domains/Webshop/CatalogueFeed.php
ADR: 0123
Search keywords (TAK-0039): the Excel export has an info-only column Zoekwoorden; the shop search ranks a hit in name/code/category 5 points above the same hit in an alias or keyword (`hub/backend/src/webshop/search.js`). Not yet: reading the column back in on import, AI concept for keywords + short meta description.
