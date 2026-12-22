# Composed product (Melding: TAK-0373)

1. **Done:** migration 0660, ADR 0174; parts and price on the article screen, assembling and taking apart, derived reservations of
   parts, purchase proposal, pick screen, one composed product in the test data (`TEST-SET-6`).
2. **Not included:** composed products inside composed products, labour time, installation templates (TAK-0367).
3. **Choices of the builder:** ADR 0174. The webshop counts what can still be made as available. The composition is part of the right
   to change prices.
4. **Also fixed:** the mocks of the article and pick screens in the e2e tests were out of date, so those tests checked an error
   message. Restoring a record from a backup of an older version skips a line table that the backup does not have yet.
5. **Pre-push hook:** PHPStan now runs on the whole project, as in CI. On only the changed files it refused a push because of
   members of `OrderPageModel` that only an unchanged trait uses.
