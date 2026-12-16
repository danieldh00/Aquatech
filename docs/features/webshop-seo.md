# Zoekmachines
Admins control indexing, robots, sitemap, product feed and the Google Analytics and cookie settings of the shop.
Where: frontend/src/views/webshop/ZoekmachinesView.vue, backend/app/Domains/Webshop/SeoSettings.php, backend/app/Domains/Webshop/CatalogueFeed.php
ADR: 0123
Search keywords (TAK-0039): the Excel export and import have a column Zoekwoorden (cleaned: trimmed, no doubles, max 500; an empty cell leaves the keywords alone; the import preview shows the change). Not yet: AI concept for keywords + short meta description, ranking name hits above keyword hits in the shop search (needs `hub/backend/src/webshop/search.js`, frozen: Daniël's OK first).
