# AbortSignal on route leave (TAK-0193 part 3)

1. **What is there:** `useLeaveSignal()` + `isAbortError()` (`frontend/src/composables/useLeaveSignal.ts`, spec). First
   use: Prijsfactor price overview. The api client already passes `signal` through.
2. **What not yet:** adopt in the other fetch functions (they take no `signal` yet; add an optional last parameter per
   function when a screen adopts it). A global router abort was rejected: preloads started in `beforeEach` would be
   cancelled.
3. **Split OfferteView/WerkorderView: not done.** The lines block of OfferteView (550 lines) uses 57 identifiers of the
   script; extracting it needs a composable for the quote form state first (own thread, hot file, run alone).
   The five dialogs (~230 lines) are the easy first cut.
