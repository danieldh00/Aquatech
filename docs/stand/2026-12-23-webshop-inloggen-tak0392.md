# Webshop, sign-in and security review fixes (Melding: TAK-0392)

1. **What is there:** the findings of the code review of 2026-12-23 about the shop, sign-in and sessions are fixed, each with a test. Behaviour is described in `docs/features/login-and-two-factor.md`, `webshop-account-vue.md`, `webshop-specificatiefilters.md`, `webshop-content.md` and `price-agreements.md`.
2. **Database:** one new table, `invitation_tokens`. The migration copies the open invitations, so links that were already mailed keep working.
3. **Choices of the builder:** an earlier recording of the old shop had an empty block "Populaire producten" and judged stock and price per artikelgroep under a specification filter; the parity tests now name these as deliberate deviations.
4. **Manual work for the owner:** none.
