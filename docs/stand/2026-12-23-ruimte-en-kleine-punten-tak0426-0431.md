# Room between blocks and small points (TAK-0426, TAK-0429, TAK-0430, TAK-0431, TAK-0434 to TAK-0436)

**Done**
- Shared cause of parts that touch: `--space-1` to `--space-4` were used in 20 places and never defined, a dialog and a plain
  form had no rhythm, and buttons in a table cell had no room. Solved in `huisstijl.css`, `main.css` and `UiTable`.
- All 118 screens of the e2e list with their dialogs were checked at 1440 and 375 px: 11 screens had the fault, none is left.
- Guards: crowding check per screen and dialog, a test for states behind a click, and a test for undefined CSS variables.
- Orderpick, task bell, reset link, nacalculatie, online quote and mail preview: see `changes/ruimte-en-kleine-punten.md`.
- "Btw verlegd" (TAK-0434): the full quote and the full draft invoice say `reverse_charge_allowed`, so the choice shows after
  reopening, on or off. One rule (`CustomerDirectory::foreignVatApproved`) replaces three copies; the VAT calculation is unchanged.
- Draft invoice (TAK-0435): lines keep their real VAT rate with reverse charge (`Invoice::vatRateOf` gives 0 where it is read),
  also from a quote or work order; `InvoiceLifecycle::finalize` writes 0. Final invoices are never changed.
- Every answer of the shop password reset goes through the same minimum time (TAK-0436).

**Not in this PR**
- A draft invoice that was saved with reverse charge before this change already has 0% on its lines; set the rate by hand.
- A draft deposit invoice of a quote with reverse charge is one agreed amount at 0%; when the choice goes off there, set the rate by hand.
- Orders have no switch for reverse charge after they are placed, so their lines stay as they are.
- A state that only shows after a choice is checked when it has a test in `e2e/crowding.spec.ts`; not every state has one.

**Choices**
- A reset link that does not work gives one text for every reason, takes the same time and is limited per visitor.
- Tasks need the right to edit; someone with only the right to view no longer sees them.
- The preview of a mail embeds the logo; its content security policy is unchanged.

**Work for the owner**
- None.
