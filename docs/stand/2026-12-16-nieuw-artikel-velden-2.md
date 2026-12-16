# New article page: price, stock display and specification fields (TAK-0084)

Melding: TAK-0084. `ArtikelNieuwView.vue` now offers next to Basis and prices: purchase transport cost, price method + own factor, shop stock display (+ days for "In nalevering"), specification rows and the rich-text `DescriptionEditor` (replaces the plain textarea). All go in the one `POST /api/articles` (validated by the shared `ArticleFields` rules).
Still on the article screen after saving (need an article id): suppliers, packagings, pictures/PDFs, stock settings, delivery rules, sub-articles.
Tests: `ArtikelNieuwView.spec.ts`.

## Part 2: draft in the background
"Verder invullen" on the new-article page creates the article and archives it at once (same create call, then archive). The blocks that need an id then show on the page: stock settings, packagings, suppliers, pictures/PDFs, sub-articles (group). Opslaan updates the draft and restores it; Annuleren deletes it (stays archived if something refers to it). Code, kind and group are fixed once the draft exists. An abandoned tab leaves an archived draft in the archive.
