# Restore of one article and archived parts (TAK-0454)

**Done**
- A restore of one article from a backup is refused when it would leave an active composed article with an archived part: the composed article comes back while a part is in the archive, or a part comes back as archived while an active composed article uses it. Nothing changes then, and the answer gives the reason.
- An article that was archived in the backup still comes back into the archive with its archived part.

**Choices**
- The existing texts and checks of the article screen are used (`Compositions::restoreProblems` and `usedIn`), under the lock the restore already takes.

**Not in this PR**
- The full restore of the whole database.

**Work for the owner**
- None.
