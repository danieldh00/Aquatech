# Indeling (merken en soorten)
Articles are classified by brand and kind; the article code is built from them and never changes after it is issued.
Where: frontend/src/views/IndelingView.vue, backend/app/Domains/Articles/ArticleCode.php, backend/app/Domains/Articles/CodeRegistry.php
ADR: 0023
Merging categories (TAK-0195, right `beheer`): in Indeling tick categories and "Samenvoegen…" into one target; articles and subcategories move along, the merged categories are deleted and their shop address redirects (301) to the target. A preview counts what moves and which rules (price factor, discounts, freight, specifications) go with the merged categories. Where: frontend/src/components/articles/CategoryMergeDialog.vue, backend/app/Domains/Articles/Categories/CategoryMerge.php, backend/app/Domains/Webshop/Redirects/ShopRedirects.php
Category order (Melding: TAK-0368): `fetchCatalogue()` in frontend/src/api/articles.ts returns the categories in tree order (`categoryTreeOrder`: main category, its subcategories, next main category; per level by sort, then name). Every category dropdown and list follows that order by filtering only; do not sort again in a screen.
