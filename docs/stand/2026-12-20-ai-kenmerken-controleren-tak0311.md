# AI-kenmerken controleren (TAK-0311, S-04)

## Wat er staat
- Migration 0650 `articles.specifications_draft`; lookup and PDF reading write drafts with source and quote.
- `SpecDrafts` (store, decide), `DecideSpecDraftsController`, list filter, catalogue counts.
- Frontend: card `ArticleSpecDrafts`, banner + pill + filter on Artikelen (mockup option C, chosen by Daniël).
- Tests: `SpecDraftsTest`, updated `ArticleSpecResearchTest` / `ArticleSpecReadingTest`, `ArticleSpecDrafts.spec.ts`, `ArtikelenView.spec.ts`.

## Wat nog niet
- "Alle N accepteren" per row in the list (mockup C): accepting is done on the article via "Bekijken".
- Existing specifications found by the AI before this change stay as they are (already live).

## Keuzes van de bouwer
- Separate column instead of a flag per spec row: every reader of `specifications` (shop feed, JSON-LD, SEO) stays unchanged and can never show a draft.

## Handwerk voor de eigenaar
- None.
