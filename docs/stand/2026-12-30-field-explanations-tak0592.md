# Field explanations behind a question mark (TAK-0592)

- Built: `UiHelp`, used by `UiField` (`hint`), `UiCard` (`help`) and around the label of checkboxes. How to use it: `docs/features/reusable-ui-kit.md`.
- Every `hint` of a field moved at once; hints with a current value, a calculated value or a warning became `status` and stay visible (the melding asks for that when in doubt).
- On the article screen the explanation of a whole block sits behind a "?" next to the block title as well.
- Kept visible on purpose: introductions of a page or card on the other screens, empty lists ("Nog geen ..."), warnings, and the customer side (webshop, portal, guest planner).
- Owner: nothing to do.
- Along with it, from the review of PR 1341 (TAK-0594): smaller pictures carry the hash of the picture they were made from, so a picture that was replaced meanwhile keeps its own versions; and a background run in which requests failed tries again at the next start instead of the next day.
