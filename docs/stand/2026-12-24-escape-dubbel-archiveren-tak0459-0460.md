# Dialogs closed by Escape twice, and archiving a group twice (TAK-0459, TAK-0460)

**Done**
- A dialog that the browser closes by itself (a second Escape in a row) tells its screen. The conflict question of the live page editor comes back at the next save or Publiceren, never over the other version; "+ Nieuw…" opens again. The same gap is closed in the question about unsaved changes (Escape twice = Blijven) and in the two questions about the kind of a quote.
- Archiving an article that is already archived changes nothing, on the article page (read again under the lock) and in the bulk action. A group keeps one archive time with its sub-articles, so they come back together.

**Choices**
- A new page that is being made while its dialog is closed still opens; when making it fails, the dialog comes back with the reason.
- Archiving again writes no audit line, and does not count in the bulk result.
- Archiving an archived group again no longer takes along a sub-article that was restored on its own.

**Not in this PR**
- Repair of groups whose sub-articles already have another archive time: restore those sub-articles by hand.

**Work for the owner**
- None.
