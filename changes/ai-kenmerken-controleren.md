---
titel: AI-kenmerken eerst controleren voor ze in de webshop komen
---

## Nieuws
- [voorraad] Kenmerken die de AI vindt (opzoeken op internet of uit een PDF) komen eerst als concept binnen, met bron en citaat. Ze staan pas in de webshop nadat je ze accepteert.
- [voorraad] Bovenaan Artikelen staat een melding als er kenmerken te controleren zijn. "Toon deze artikelen" filtert de lijst; op het artikel accepteer je ze één voor één of allemaal, of gooi je ze weg.

## Changelog
- Melding: TAK-0311 (go-live audit S-04, mockup optie C).
- Migration 0650 `articles.specifications_draft` (jsonb, default `[]`). `ArticleSpecResearch` and `ArticleSpecReading` store validated rows (name, value, source, quote) there through `SpecDrafts::store`; `SpecValidator` checks names against own specifications and drafts. `specifications` (shop, feed, JSON-LD) is untouched until accepted.
- `POST /api/articles/{article}/specs/drafts` (`DecideSpecDraftsController`): accept or reject, all or by name; audit events `articles.spec_drafts_accepted` / `articles.spec_drafts_rejected`.
- List filter `spec_drafts=1`, `spec_draft_count` per list row, `specification_drafts` on the article detail, catalogue `kpis.spec_draft_articles` and `spec_draft_specs`.
- Frontend: `ArticleSpecDrafts.vue` card, banner and pill on `ArtikelenView`.
- Melding: TAK-0308 (best-practice follow-ups, part 1; no visible change). `eslint-plugin-vuejs-accessibility` (dev dependency, approved on the melding) runs in `npm run lint`; files with findings are listed in `eslint.config.ts` as a baseline, new files are checked in full. Four index `:key`s replaced by stable ids (conventions baseline lowered). `fetchArticles`/`fetchArticle`/`fetchCatalogue` take a `signal`; `ArtikelenView` and `ArtikelView` use `useLeaveSignal`. `IndelingView` (983 -> 510 lines) split into `IndelingCategoryDialog`, `IndelingBrandDialog`, `IndelingKindDialog`. `PriceListImport` (792 -> 567 lines) split into `PriceListColumns` and `PriceListSuggestions`.
