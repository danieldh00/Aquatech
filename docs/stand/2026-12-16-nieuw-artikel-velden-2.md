# New article page: price, stock display and specification fields (TAK-0084)

Melding: TAK-0084. `ArtikelNieuwView.vue` now offers next to Basis and prices: purchase transport cost, price method + own factor, shop stock display (+ days for "In nalevering"), specification rows and the rich-text `DescriptionEditor` (replaces the plain textarea). All go in the one `POST /api/articles` (validated by the shared `ArticleFields` rules).
Still on the article screen after saving (need an article id): suppliers, packagings, pictures/PDFs, stock settings, delivery rules, sub-articles.
Tests: `ArtikelNieuwView.spec.ts`.
