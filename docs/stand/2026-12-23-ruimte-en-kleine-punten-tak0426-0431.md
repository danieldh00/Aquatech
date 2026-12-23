# Room between blocks and small points (TAK-0426, TAK-0429, TAK-0430, TAK-0431, TAK-0434)

**Done**
- Shared cause of parts that touch: `--space-1` to `--space-4` were used in 20 places and never defined, a dialog and a plain
  form had no rhythm, and buttons in a table cell had no room. Solved in `huisstijl.css`, `main.css` and `UiTable`.
- All 118 screens of the e2e list with their dialogs were checked at 1440 and 375 px: 11 screens had the fault, none is left.
- Guards: crowding check per screen and dialog, a test for states behind a click, and a test for undefined CSS variables.
- Orderpick, task bell, reset link, nacalculatie, online quote and mail preview: see `changes/ruimte-en-kleine-punten.md`.
- "Btw verlegd" (TAK-0434): the full quote and the full draft invoice say `reverse_charge_allowed`, so the choice shows after
  reopening, on or off. One rule (`CustomerDirectory::foreignVatApproved`) replaces three copies; the VAT calculation is unchanged.

**Not in this PR**
- A state that only shows after a choice is checked when it has a test in `e2e/crowding.spec.ts`; not every state has one.

**Choices**
- A reset link that does not work gives one text for every reason, takes the same time and is limited per visitor.
- Tasks need the right to edit; someone with only the right to view no longer sees them.
- The preview of a mail embeds the logo; its content security policy is unchanged.

**Work for the owner**
- None.
