# Audit findings in customer data, privacy and access (TAK-0531)

**Done**
- TAK-0531: every finding of the brief, each with a test that failed on the old code.
- New page in the shop: `/account/seizoensherinneringen/` (signed link in the season reminder mail). ADR 0102, 0147 and 0156 have an addendum.
- No migration.

**Choices**
- An open invoice does not block erasing a customer, but the window names it first.
- The own phone comes back by itself after "Overal elders uitloggen": the mobile app registers it again when it opens.
- The server log keeps the place and the steps of a database error, without the query and its values.

**Not done**
- Customers cannot file a melding themselves: open choice of the owner. Until then the season mail leads to the contact page.

**Work for the owner**
- None.
