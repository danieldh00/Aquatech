# Prijsafspraken part 5: Klanten > Nieuwe aanmeldingen (Melding: TAK-0043)

1. **What exists:** screen Klanten > Nieuwe aanmeldingen (link on the Klanten overview, right `beheer`) with open business sign-ups, VIES status, what the customer pays now, a price group choice and "Indelen". API `GET /api/price-agreements/sign-ups`, `POST /api/price-agreements/sign-ups/{customer}`. A shop registration or business request with a VAT number fires `BusinessRequested`; the queued listener checks VIES and stores the result for staff. The customer pays the normal price until staff assigns.
2. **What not yet:** no list filter "Prijsgroep" on the customer list (nice to have).
3. **Builder choices:** a valid VAT number does NOT approve the business account by itself (security review: VAT numbers are public, VIES only proves the number exists); staff places every sign-up, Basis is proposed. "Indelen" with no group = business without group (normal price).
4. **Rollout:** needs the queue worker (already running for mail).
5. **Manual work for the owner:** none.
