# Autosave right after the conflict question is closed (TAK-0460)

**Done**
- The browser test of the conflict question failed twice on the release PR. Cause: the browser hides the dialog up to about 15 ms before its `close` event. A change in that gap still counted as "question open", so no autosave was planned and the question did not come back until the next change.
- The live page editor now checks whether the question is open at the moment of saving.

**Not in this PR**
- Nothing left out.

**Work for the owner**
- None.
