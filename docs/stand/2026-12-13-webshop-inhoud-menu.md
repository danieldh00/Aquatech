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

## Follow-up (review points of PR 792 and 796)

- Locks per organisation: `ShopContent::lock('content'|'images')` takes a transaction advisory lock on `shop_<scope>:<tenant>` instead of `lock table`, so one organisation no longer waits on another. Every content write takes the content lock (via `locked()`), and deleting a picture takes it too, so a part cannot start to use a picture between the in-use check and the delete.
- `UnplacedCategories` reads only `id`, `group_id`, `category_id` of the orderable, published articles, plus the old category names of articles without an own category; no full article rows.
- Menu editor: headings place nothing (`placedNames` skips them), as on the server and in the shop, so a category with the name of a heading can be added from "Nog niet ingedeeld".
