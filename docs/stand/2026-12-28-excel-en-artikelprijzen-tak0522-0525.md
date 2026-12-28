# Excel import and export, articles and prices (TAK-0522, TAK-0525, audit of 2026-12-27)

**Done**
- TAK-0522: D-006, D-007, D-036, D-038, D-053, D-071, D-082, D-094, D-108, D-129.
- TAK-0525: D-008, D-009, D-029, D-030, D-031, D-032, D-037, D-047, D-073, D-093, D-106, D-107, D-141, D-142, D-165, D-185.

**Not done**
- The article code in the prices of the webshop (`ShopPricer`) still looks at capitals; that file belongs to the webshop melding.
- A freight rule that points to a unit renamed before this change, other than the standard containers, cannot be repaired by itself. It shows a warning.

**Choices**
- No new ADR. Two people at once: the server refuses an older version with 409 `changed`, the screen shows the new values and keeps what was typed.
- `CountSheet::plain()` still rounds to 4 decimals: without it a computed price such as 10/3 would be refused.
- D-093: the button says that sub-articles are selected themselves, instead of another count.

**Work for the owner**
- None.
