# Status 2026-12-13: Beheer > Webshop-inhoud > Menu (part C)

- Tab *Menu* in `/beheer/webshop/inhoud`: the category tree as in the old screen (rename, up/down, one level back,
  under the category above, add subcategory, hide, remove with a question, details with intro, SEO title and
  description, picture and shop category names). Limit of 6 levels under a heading, as the server.
- Renaming an existing category keeps its layout: the old name becomes its shop category (`rename` in `menu-model.ts`).
- The editor stays mounted while switching tabs, so unsaved tree edits survive (as in the old screen).
- New in the view: `unplaced` (`App\Domains\Webshop\Content\UnplacedCategories`): shop categories the tree does not
  place yet, with product count and heading, for the block *Nog niet ingedeeld* (same rule as `placeIn` in the shop:
  deepest match over own category, parent, grandparent; without own category the old shop category names).
- Old vs new screenshots: `design-pariteit/beheer/{oud,nieuw}/webshop-inhoud-menu-*` in the project files.
