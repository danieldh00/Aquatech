# Prijsafspraken part 3: customer card block and check table (Melding: TAK-0043)

1. **What exists:** block Prijsafspraken on the customer card of business customers (right `beheer`): choose the price group, own agreements per category or article (korting %, opslag %, nettoprijs, optional end date), and a check table that resolves up to 50 article codes with the same resolver as slice 1 (price, source label, margin). API `GET|PUT /api/customers/{customer}/price-agreements`, `POST /api/customers/{customer}/price-check`.
2. **What not yet:** prices are not applied in webshop, quotes or orders yet (slice 4); Nieuwe aanmeldingen (slice 5).
3. **Builder choices:** saving replaces all agreements of the customer in one transaction; a nettoprijs only on an article; private customers get 422.
4. **Rollout:** no manual steps.
5. **Manual work for the owner:** none.
