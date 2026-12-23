# Guides on the test environment and small wishes (TAK-0401, TAK-0415, TAK-0419, TAK-0425, TAK-0388)

1. **What is there:** the page Handleidingen with fifteen guides for the features that wait for a test, test articles that can be
   saved, article buttons per right, a price list that only withdraws a waiting price can be saved, and five small leftovers
   (shipments after a cancel, address at checkout, e-mail in Mijn account, table Levering, "Opgeslagen" with an unreadable number).
2. **What not:** the double payment text of TAK-0415 was solved in PR 1226. A foreign or incomplete address on the customer card is
   not filled in at checkout.
3. **Builder's choices:** guides are files in the release, shown only with `TESTDATA=aan`, so production never shows them and nobody
   has to switch them off. The checkout is priced for the address that is filled in, so an island address shows the right shipping cost at once.
4. **Work for the owner:** none.
