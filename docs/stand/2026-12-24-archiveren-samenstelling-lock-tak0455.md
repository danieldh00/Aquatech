# Archiving and saving a composition at the same moment (TAK-0455)

**Done**
- Archiving and un-archiving an article, the bulk actions and the archiving of vanished articles by the price list import take the lock of the compositions before they check and write. The second of two overlapping actions waits and is then refused with the existing message.

**Choices**
- The lock comes before the first lock on an existing article, the order that saving a composition already uses, so the two cannot wait for each other.
- The price list import takes the lock per article, so a long import does not hold up other users.
- The check step of the bulk actions takes no lock: it only shows what would happen.

**Not in this PR**
- The rules and messages of compositions.

**Work for the owner**
- None.
