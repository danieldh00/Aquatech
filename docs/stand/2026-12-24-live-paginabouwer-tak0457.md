# Live page editor for the webshop (TAK-0457)

**Done**
- The start page and all pages are built in a live editor: panel on the left, the real page on the right, with drag and drop, typing on the
  page, undo and redo, pc, tablet and phone width, an example and publishing.
- The start page is a list of blocks; its blocks work on every page. New blocks: text next to a picture, and columns.
- Existing content is taken over by migration 0668; the published shop does not change.
- On a phone the panel is a sheet above four buttons.

**Choices** (ADR 0177)
- The old block form and the start page form are removed; the notice bar, contact details and footer text keep their form.
- Drafts save themselves; a change by someone else in the meantime gives a question.
- The guides of released meldingen are removed, except the two that `GuidesTest` uses as examples.

**Not in this PR**
- Free positions, own CSS, fonts and colours; a picture tab in the editor.

**Work for the owner**
- None.
