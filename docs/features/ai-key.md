# AI-sleutel en AI-kosten
Each organisation enters its own AI key and model, tests it, and sees AI usage and cost per function and user with an Excel export.
- New model: add it in `AiModels` (selectable, price); the default counts for an organisation without an own choice. A model that was selectable stays in the list, so an own choice keeps working.
- The newest models need an Anthropic organisation with 30 days of data retention; with zero retention the request is refused.
Where: frontend/src/views/koppelingen/AiSleutelView.vue, frontend/src/views/AiKostenView.vue, backend/app/Domains/Settings/Http/TestAiKeyController.php, backend/app/Domains/Settings/AiUsage.php, backend/app/Domains/Settings/AiModels.php
ADR: 0005, 0179
