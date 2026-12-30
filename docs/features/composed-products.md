# Samengesteld product
An article assembled from other articles (prefab set): its price can follow the parts, assembling moves the stock, and an order reserves the parts that still have to be used.
Where: frontend/src/components/articles/ArticleComposition.vue, frontend/src/components/articles/useComposition.ts, backend/app/Domains/Articles/Composition/, backend/app/Domains/Stock/StockBudget.php, backend/app/Domains/Stock/ComponentDemand.php
ADR: 0174
- Checkbox "Samengesteld product" in the block Basis opens the block "Samenstelling" (parts, quantity up to four decimals). Saved with the article (`components`, `composition_fixed_cents`); amounts while typing come from `POST /api/articles/composition/preview`. Right `artikelen.prijzen`.
- Price: like a normal article, or "Optellen uit de onderdelen" (price mode `onderdelen`: parts plus a fixed prefab amount). Triggers on `articles` and `article_components` keep cost and sale price in step.
- Mutatie boeken: "Samenstellen uit onderdelen" and "Uit elkaar halen" (`POST /api/stock/articles/{id}/assemblies`, movement kind `samenstellen`). The figures show how many can still be made and which part runs out first.
- Orders: assembled stock first, parts are held for the rest (Gereserveerd shows "onderdeel van CODE"), the pick screen lists the parts with their location, shipping makes and books them. The purchase proposal proposes the short parts, never the product.
- Never visible in the webshop or on customer documents. Reusable: `StockBudget` for any question "how many can be delivered".
- A part of an active composed product is never archived: not on the article, not in bulk and not as a vanished article of a price list (reported as failed there).
- Saving parts (new, changed or copied article) takes one lock per organisation and repeats the check inside the transaction (`Compositions::save`), so two saves at once never store A = [B] and B = [A] (Melding: TAK-0446).
- Archiving and un-archiving (article, bulk, vanished article of a price list) check and write under the same lock, taken before any row lock (Melding: TAK-0455).
- A phased-out part ("Uitlopend") is not archived while the composed product is active; the dashboard shows it as a task (Melding: TAK-0589).
