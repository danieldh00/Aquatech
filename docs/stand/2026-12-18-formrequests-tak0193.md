# FormRequests for 31 controllers (TAK-0193 part 2)

1. **What is there:** 31 controllers from the `inline_validate` baseline now type-hint a FormRequest next to them
   (`<Name>Request`, same rules, same JSON 422). Baseline 53 -> 22 (`backend/tests/Fixtures/conventions-baseline.json`).
2. **What not yet:** 22 controllers left: dynamic rules (built in a variable), several validations, `Validator::make`,
   `StoreQuoteFromPlan` (an access check runs before validation: moving it would turn a 403 into a 422), no
   `Request $request` in `__invoke`. Also not done: `DB::table` back to Eloquent, `ShopContentController` `all()`,
   frontend items (AbortSignal composable, split OfferteView/WerkorderView, theme colors, index keys), migration 0644 FKs.
3. **Builder choices:** converted mechanically (script), checked with `php -l`; backend tests only run in CI.
