# Shorter Beheer menu, fewer switches (TAK-0469, TAK-0470, TAK-0471)

**Done**
- Three screens left Beheer: Zakelijke kortingen, Overname oude app and the second Plannen. Old addresses open Prijsafspraken, the start of Beheer and Installatie > Plannen.
- The category discount of Zakelijke kortingen is out of the price calculation. It set no price a visitor saw or paid: every signed-in business customer is priced with Prijsafspraken, everybody else with the private price. A test keeps that with rows in the table.
- The mobile app has three switches: the app, push, and Klantnotities. A part follows the module it is about, on the screen and in the API.
- Seven Beheer screens sit under three entries with tabs: Huisstijl, Betalen (Mollie), Logboeken. Addresses, rights and modules per screen did not change.

**Choices**
- The table `shop_category_discounts` and stored values of removed switches stay; nothing reads them. Merging categories still moves the rows.
- A search in the menu shows the tab itself under its old name.
- `BeheerLayout` asks before leaving a form with unsaved input. That also covers Instellingen, Microsoft 365 and AI-sleutel, which share the form of Mollie.
- With one tab left for a user there is no tab strip.

**Not in this PR**
- Dropping the table.
- A right for Notities in the mobile app: everybody who may use the app has it.

**Work for the owner**
- None.
