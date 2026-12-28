# AI-koppeling (MCP)
Claude or ChatGPT connect to the app through OAuth and can look up customers, articles and prices, make draft quotes, work orders and plans, book hours and create Excel reports.
Where: backend/app/Domains/Mcp/, backend/app/Domains/AiConnector/, frontend/src/views/AiKoppelingView.vue, frontend/src/views/KoppelenView.vue
ADR: 0025, 0065
The customer card shows open amounts, quotes and work orders only with both the right of the user and the scope given to the AI app. The work order tools refuse while the module Werkorders is off. Prices are calculated per asked quantity. Ended connections are removed daily after a week (`model:prune` with `OAuthGrant` named, because Laravel only looks in app/Models) (Melding: TAK-0394).
- A quote or work order with the same title and customer that the same user made a few minutes ago is asked back instead of made twice (`Tools/DuplicateDraft`, argument `ookAlsHetDubbelLijkt`); an AI app repeats a call that got no answer in time (Melding: TAK-0531).
- The consent screen says "alleen concepten" only when none of the scopes `klanten.aanmaken` and `werkregistratie.boeken` is asked. Add a new scope that writes directly to `DIRECT_SCOPES` in KoppelenView.vue (Melding: TAK-0531).
