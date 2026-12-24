# ADR 0178: Place pages from one template

Status: accepted (2026-12-24). Melding: TAK-0464. Builds on ADR 0138 (webshop content with drafts) and 0177 (live page editor).

## Context
The owner wants a page per place ("beregening in <place>"), made simply, from a template. The old site had 32 of them that were 98 to 99.9%
the same text. Search engines treat such pages as doorway pages and may lower the whole site for it.

## Decision
1. **One template, filled in when the page is drawn.** `{plaats}` becomes the name, the block `place-text` becomes the own blocks of the place.
   Nothing is copied, so a published change of the template reaches every place at once.
2. **No migration.** A place is a normal page (`page:<slug>` in `shop_content`) of kind `plaats` that holds only its name, its own blocks and,
   if wanted, its own texts for search engines. The template is the page `plaatspagina-sjabloon` of kind `sjabloon`; that address and kind
   always go together. Drafts, publishing, going back, the check on a newer version and the live editor work as for every page.
   While no template is published the shop uses a standard one (`ContentDefaults::placeTemplate`).
3. **Address** `/beregening/<place>/`, with an overview on `/beregening/`. The template stands for the overview in the footer (its column).
   Without a published place the overview does not exist.
4. **Search engines only get places with text of their own**: at least 80 words (`PlacePages::MIN_OWN_WORDS`), and less than half of
   the rows of five words may also stand on another place page, with the name of the place taken out. Other places have noindex and are not in the
   sitemap; visitors can open them. Beheer shows the reason per place.
5. **Several at once**: a list of names gives a draft per name (existing ones are skipped and reported), and all drafts can be published in one go.
6. **In the editor** a place shows between the blocks of the template, which cannot be changed there. In the template `{plaats}` stays visible,
   because its texts are typed on the page itself.

## Consequences
- Places count for the limit of 300 pages, and a place cannot have the address name of another page.
- Two places with nearly the same own text are both kept out, not only the newer one.
- Texts are compared when the page, the overview, the sitemap or the list in Beheer is made; with 300 places that is a few hundredths of a second.
- Not built: texts per place written by AI, a map, redirects from the addresses of the old site.
