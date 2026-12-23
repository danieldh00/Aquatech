# Server answers and number input (Melding: TAK-0380, TAK-0381)

1. **What is there:**
   - TAK-0380: the screens accept every valid answer of the server (new purchase order, direct receipt, stock count, customer documents, price agreements, work orders, articles). Creating a purchase order and a direct receipt carry an idempotency key: the same request sent twice books once. Recorded API answers are parsed by the frontend schemas in CI (`docs/features/reusable-api-contracts.md`).
   - TAK-0381: one number reader for all screens (`docs/features/reusable-number-input.md`). Unreadable text shows a message at the field and nothing is saved. The specification import keeps decimals of number cells.
2. **What not yet:** the Excel and API number format is unchanged, apart from the specification import.
3. **Choices of the builder:** `inputToFactor` keeps reading "1.850" as 1.85, because a factor is never 1000 or more. A quote or work order with one unreadable number is not saved at all, so no half of a change is stored.
4. **Manual work for the owner:** none.
