# Prijsafspraken part 5: Klanten > Nieuwe aanmeldingen (Melding: TAK-0043)

1. **What exists:** screen Klanten > Nieuwe aanmeldingen (link on the Klanten overview, right `beheer`) with open business sign-ups, VIES status, what the customer pays now, a price group choice and "Indelen". API `GET /api/price-agreements/sign-ups`, `POST /api/price-agreements/sign-ups/{customer}`. A shop registration or business request with a VAT number fires `BusinessRequested`; the queued listener checks VIES and a valid number makes the customer business in group Basis (the request stays open so it stays in the list). Invalid or VIES down: normal price until staff assigns.
2. **What not yet:** no list filter "Prijsgroep" on the customer list (nice to have).
3. **Builder choices:** a valid VAT number now approves the business account by itself (customer group zakelijk + Basis) instead of waiting for staff; staff still confirms in the list and only then the approval mail goes out. "Indelen" with no group = business without group (normal price).
4. **Rollout:** needs the queue worker (already running for mail).
5. **Manual work for the owner:** none.
