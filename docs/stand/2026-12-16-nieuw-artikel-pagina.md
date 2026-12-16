# Status: new article as a full page (part 1)

Melding: TAK-0082. "+ Artikel" opens the page `/artikelen/artikel/nieuw` (route id `nieuw` handled by `ArtikelRouteView.vue`, view `ArtikelNieuwView.vue`) instead of a pop-up; Artikelgroep, Soort, free or built Code, Basis and prices are saved once, a duplicate code shows at the field, then the page turns into the normal article screen (`router.replace`). Tests: `ArtikelNieuwView.spec.ts`, `ArtikelenView.spec.ts`.

Follows (part 2): the blocks that need a saved article (suppliers, packagings, picture and PDF's, webshop text, sub-articles) on the new page itself, preferably by one shared component for new and existing articles.
