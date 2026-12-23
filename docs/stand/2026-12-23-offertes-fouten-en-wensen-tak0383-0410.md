# Quotes: review findings and wishes (Melding: TAK-0383, TAK-0398, TAK-0409, TAK-0410)

1. **What is there:**
   - TAK-0383: the findings of the code review about quotes, each with a test that failed first. The plan link that a save wiped is kept, which TAK-0366 needs.
   - TAK-0398: "Werkadres" on an Installatie quote (screen, PDF, mail, public page, shop account, Excel) and on the work order (screen, print, appointment, mobile app). Handel keeps "Afleveradres".
   - TAK-0409: the block "Bestelling" appears right after Akkoord; "Kiezen uit" follows the tree of Indeling.
   - TAK-0410: "Inhoud tonen aan klant" per post and template, "Tonen" per article.
2. **What not yet:** the memory of a removed shipping line lasts while the quote is open. After opening it again, a change of the lines adds the line again.
3. **Choices of the builder:**
   - The switch is off for every existing post and template. Hiding an article is stored as `hidden`, so an article added later is shown.
   - The same article in several combinations is one row for the customer. Rows of hours are never shown.
   - The contents are text lines on the invoice, without an amount. When they would not fit within the maximum number of lines they are left out, so the invoice itself is never refused.
   - The contents are part of the version of the quote, so a customer who has an older page open must read it again before signing.
   - A deposit outside 1 to 90 percent is refused at the field instead of being changed silently.
4. **Manual work for the owner:** none.
