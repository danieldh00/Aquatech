# Category order and Voorraad boeken Excel (Melding: TAK-0368, TAK-0369)

1. **What is there:**
   - TAK-0368: `fetchCatalogue()` (and `fetchShippingClasses()`) return the categories in tree order through the existing `categoryTreeOrder()`. Every dropdown and list only filters that list; the own alphabetical sorts are gone.
   - TAK-0369: the Voorraad boeken Excel has the article's own name in Omschrijving and the article group in a new last column Hoofdproduct. Import and row order are unchanged.
2. **What not yet:** the rows of already saved rules (Zakelijke kortingen, Levermethodes, supplier discounts) keep the order in which the API returns them; only their dropdowns follow the tree. The webshop menu is out of scope.
3. **Choices of the builder:** order in the API client instead of per component, so a new screen cannot forget it; Hoofdproduct is at most 20 wide (`maxWidths` of `XlsxWriter`).
4. **Manual work for the owner:** none.
