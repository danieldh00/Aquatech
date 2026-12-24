# ADR 0177: Live page editor for the webshop, one set of blocks

Status: accepted (2026-12-24). Melding: TAK-0457. Builds on ADR 0138 (webshop content with drafts) and 0154 (shop in Vue with SSR).

## Context
Pages were built in a form with blocks; how the page looked was only visible in another tab. The start page was a fixed row of
sections inside the part `site`, so its order could not change and its sections could not be used elsewhere. The owner chose the
layout with the panel on the left from three mock-ups.

## Decision
1. **The start page is a list of blocks**, stored under its own key `home` in `shop_content`, with draft, published and previous like
   every part. The ten old sections became blocks of the same name; the main categories, the planner and the popular products, which had no
   settings, are blocks too. A section that was switched off became a block that is hidden on pc and phone, so its content is kept.
2. **One set of blocks for every page** (`BlockSanitizer::TYPES`, at most 40 per page). `BlockModels` resolves them for the shop,
   `ShopBlock.vue` draws them. Blocks that need the full width stand between the cards of a page (`block-flow.ts`).
3. **Look per block**: background (none, white, green, navy), space (small, normal, large), shown on pc, shown on phone. Only what differs
   from the normal look is stored. Small is always less than the normal space of that block and large always more. Empty space of
   its own is a block (`space`, four heights). The page gets classes, never styles: the content security policy allows no inline style.
4. **The editor shows the shop's own page.** `POST content/preview` builds the view model with the code of the shop for blocks that are not
   saved, and the app draws it with the shop components in an iframe without an address (`srcdoc`) with the shop's stylesheets. The
   frame gives the real screen width of a pc or phone. The public pages stay closed for iframes; no shop address had to be opened.
   Marks for the editor come from an injected context (`edit-context.ts`) that a visitor's page does not have.
5. **Texts are typed on the page**; the block someone types in is not redrawn until it is left. Rich text still uses `execCommand`: the
   only way that keeps the browser's typing history, without a new dependency. The server cleans every value again.
6. **Drafts save themselves** two seconds after the last change. `seen` holds the version the screen knows (null = none is stored). Any other stored
   version, also a page that was deleted or made in the meantime, gives 409 and a question, never a silent overwrite; publishing, discarding and going back
   check it too. Leaving `seen` out means: save over it. The version is the time of the last change in seconds, so two saves in the same second count as one.
7. **Take-over** (migration 0668): published, previous and, when it changes the start page, the draft. The part `site` keeps its old
   sections untouched, so the version before this one still works after going back. Without a stored `home` the shop uses the old
   sections of `site` (`HomeBlocks::shown`).

## Consequences
- Once the start page is published as blocks, pictures that only the old sections in `site` still use can be deleted. Going back to the
  app version before this one then shows those old sections without that picture.
- Agreed terms and the check of the shipping page read the texts of the blocks (`ShopKnowledge::htmlOf`), without blocks that are hidden everywhere.
- The golden comparisons with the old shop still hold; the tests turn the recorded sections into blocks first.
- One deliberate difference: a page from Beheer with an article that has choices now loads the script for the choice list. The old shop forgot it, so the choice
  did not change the price there.
- Two people in one page at the same time: the second one to save gets the question which version to keep.
- The header and footer of the shop show in the editor but are edited in Webshop-inhoud (details) and the menu.
- Styles and scripts of the shop are kept by browsers for a year on their address, so `?v=` holds the release and
  a keyed hash of the build (never the commit itself).
- Not built: free positions, own CSS, own fonts or colours.
