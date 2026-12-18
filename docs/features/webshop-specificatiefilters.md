# Webshop: filters op specificaties
Filters on technical specifications on category and search pages of the shop. Melding: TAK-0162.
Where: backend/app/Domains/Webshop/Storefront/Models/ShopSpecFilters.php (filtering, counts, chips; per variant: an artikelgroep fits when one subartikel fits all choices and its card then lists only those, "N van M passen"), BrowsePageModel.php and SearchPageModel.php (`specFilters` in the models), frontend/src/shop/components/SpecFilters.vue and SpecFilterChips.vue.
Address: `f-<key>=<value>` (repeatable; for vaste stappen the lower bound of the class), `f-<key>-van` / `f-<key>-tot` for a range. Options with 0 results are hidden; every link and form keeps the other filters; "Wis filters" drops them all. Also on the /test/ previews.
Layout: option A on the melding: blocks in the existing side bar with the price-filter style; on a small screen a "Filters" link jumps to them. Tests: frontend/src/shop/__tests__/spec-filters.test.ts.
