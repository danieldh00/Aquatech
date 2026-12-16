# Variant value length, proposal style, stock display in the shop (TAK-0142, TAK-0139)

## TAK-0142 "Onder hoofdproduct zetten" with long variant names
- A variant (option) value may be as long as an article name: `ArticleFields::VALUE_MAX = 200` replaces the 40-character limit in sub-article create, merge, link, regroup, option values on the article and the legacy importer. Values are jsonb, so no column change.
- A too-long value in Link/Merge now gives a plain message with the article code (`value_too_long`: "Variantnaam van WC-6488 is te lang (max. 200 tekens).") instead of "Values.<id> mag niet langer zijn dan 40 tekens."; the dialog outlines the field of that article.
- The variant name proposal follows the style of the sub-articles the main product already has (`proposeVariantNamesLike`): "Stroomkabel 4 x 1,5 – 10 meter t.b.v. …" becomes "4 × 1,5 × 10 meter" next to siblings "4 × 1,5 × 40 meter". Without siblings the old proposal (part that differs) applies.
- The dialog is wider (`UiDialog wide`) and the variant input has a minimum width of 20 rem.
- Tests: `SubItemOrderTest` (long value accepted, 201 refused with code), `variant-names.spec.ts`.

## TAK-0139 stock display in the shop
Cause: the new app stores the choices as `op_voorraad` and `met_aantal`; the shop pages know them as `voorraad` and `aantal`, so `StockDisplay.displayOf` returned nothing and the shop fell back to automatic. `storefront-data.js` (`shopStockDisplay`) now maps the new names; other choices already matched. Test in `hub/backend/test/storefront.test.js`.
