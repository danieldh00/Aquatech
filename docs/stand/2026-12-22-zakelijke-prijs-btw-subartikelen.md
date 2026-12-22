# Shop business price, VAT once per rate, Subartikelen table (Melding: TAK-0332, TAK-0339)

1. **What is there:**
   - F-02: a signed-in business customer sees on product, category, search, home and wholesale pages the price of its Prijsafspraken, as the cart charges it (`ShopPricer::customerCatalogue` / `unitPrices`, `CustomerShopPrices`, cached 30 s per customer in the file store). The wholesale window prices each row at its minimum and every tier with the cart's line price and no longer shows the fixed-discount note.
   - F-03: `ManualOrders::totals` computes VAT once per rate over lines plus shipping, as `InvoiceMath` and the checkout summary; `OrderPlacer` and `OrderEditor` use it. Order, Mollie amount and invoice match to the cent (test with 10,01 + 5,02 and a sweep).
   - TAK-0339: Subartikelen card on the shared `UiTable` (new prop `rowAttrs`), new shared `UiRowMenu` (fixed panel, never clipped by the table wrapper), preview dropdown as `UiField` + `UiSelect`.
2. **What not yet:** the old settings Beheer > Webshop > Zakelijke kortingen and the fixed wholesale discount on the customer card still exist; they no longer change any price a signed-in customer sees or pays. Removing them is a separate choice for the owner. Orders placed before this PR keep their stored totals.
3. **Choices of the builder:** fix the order side (VAT once per rate, as the invoice and checkout already did) rather than let the invoice copy the order; overlay the customer's prices on the shared cached catalogue per request instead of building a catalogue per customer; at 375 px the Subartikelen table scrolls sideways like every other app table (no stacked cards).
4. **Manual work for the owner:** none.
