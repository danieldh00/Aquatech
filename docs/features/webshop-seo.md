# Zoekmachines
Admins control indexing, robots, sitemap, product feed and the Google Analytics and cookie settings of the shop.
Where: frontend/src/views/webshop/ZoekmachinesView.vue, backend/app/Domains/Webshop/SeoSettings.php, backend/app/Domains/Webshop/CatalogueFeed.php
ADR: 0123
Search keywords (TAK-0039): the Excel export and import have a column Zoekwoorden (cleaned: trimmed, no doubles, max 500; an empty cell leaves the keywords alone; the import preview shows the change). Shop search ranks name hits above keyword hits (`NAME_WORD_BONUS` in `hub/backend/src/webshop/search.js`, change approved by Daniël 2026-12-16).
AI concept (TAK-0039): in the article form, button "Voorstel van AI" (`POST /api/webshop/articles/{id}/seo-suggestion`, right `voorraad`, `backend/app/Domains/Webshop/Seo/`) adds new words to Zoekwoorden in the form (unsaved edits stay, max 500 characters) and fills the search engine description (max 160) when it is empty. Nothing is saved until "Webshop opslaan". Uses the organisation's AI key and the daily AI ceiling; usage feature `zoekwoorden_voorstel`.
