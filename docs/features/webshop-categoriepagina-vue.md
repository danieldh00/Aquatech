# Webshop categoriepagina's in Vue
The main category (`/groep/<naam>/`) and category pages (`/categorie/<naam>/`) of the shop built from Vue components and rendered on the server (Inertia SSR), pixel-identical to the old pages.
Where: the real addresses; preview (noindex) on `/test/groep/<naam>/` and `/test/categorie/<naam>/`. backend/routes/shop.php, backend/app/Domains/Webshop/Storefront/ (ShopPageRenderer shared with the product page, BrowsePageController for the test addresses, LiveBrowsePageController), frontend/src/shop/ (pages/BrowsePage.vue, SideTree, PriceFilter, CategoryBlocks, BrowseList, PlannerPromo, ProductCard with the Verpakking choice).js (browsePageModel on /__shop-vm/groep|categorie/), ops/docker/web/nginx.conf (location ~ ^/(groep|categorie)/).
ADR: 0154 (with the rollout addendum)
Page data, access rules, notices and redirects are built in Laravel (`Storefront/Models/`, Melding: TAK-0183) and every form POST is handled by Laravel (`Storefront/Forms/`, TAK-0181/0184); the old Node storefront and the fallback to it are gone (TAK-0201). frontend/src/shop/__tests__/browse-page.test.ts compares the Vue page with golden answers recorded once from the old storefront (`frontend/src/shop/__tests__/golden/`).

## Schakelaar en snelheid
Page data, access rules, notices and redirects are built in Laravel (`Storefront/Models/`, Melding: TAK-0183) and every form POST is handled by Laravel (`Storefront/Forms/`, TAK-0181/0184); the old Node storefront and the fallback to it are gone (TAK-0201).
Offer on a card (TAK-0546): a card shows the old price, "Aanbieding -10%" and the last day (`PromoNote.vue`, `promoText()` in `format.ts`), and follows the chosen sub-article; with a packaging chosen the line is hidden.
