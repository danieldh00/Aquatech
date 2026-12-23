# Display errors, stock and lost input (TAK-0441, TAK-0446, TAK-0448)

**Done**
- TAK-0441: off switch and cards on Modules aan/uit, filters on Werkorders, buttons in the action bar of the mobile app, search field of the Kennisbank. The CSS variable test no longer counts planner definitions for the app.
- TAK-0446: the sales report uses the cost price for articles without stock keeping, their returns book no stock, and a composition is checked again under a lock when an article is added, changed or copied.
- TAK-0448: the planner waits for the save before it switches plans and asks when that fails; typed kilometres stay when a lookup answers late.

**Choices**
- The report uses the cost price of today for articles without stock keeping: no price per sale is kept for them.
- A return of such an article that is taken back gives its purchase value back in the report, like any other article.
- The planner waits at most 10 seconds for a save, then the user decides.
- Found while testing: a change made less than 4 seconds before closing the planner without a connection was stored in the browser as "already saved", so the next visit dropped it. Fixed here.

**Not in this PR**
- A price per sale for articles without stock keeping.

**Work for the owner**
- None.
