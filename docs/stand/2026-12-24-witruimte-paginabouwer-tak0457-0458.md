# Space on pages of the live editor (TAK-0457 follow-up, TAK-0458)

**Done**
- Block "Witruimte" (`space`): empty space in four heights, on every place of a page.
- "Ruimte boven en onder" works on every kind of block, in and outside a card: small is less than normal, large is more. An e2e test
  measures every kind of block with the real styles.
- No double space above the heading of a text; the last section keeps 48 px to the footer, as the standard start page had.
- The files of the shop get a new address with every build. The test environment gets builds without a release, so browsers kept the old
  `winkel.css` for a year and the look of a block did nothing there.
- A main category with an underscore stays linked to an article and to the block Artikelen (TAK-0458).

**Known**
- On a phone a big heading at the very top is edge to edge already, so "Klein" equals "Normaal" there.

**Work for the owner**
- None.
