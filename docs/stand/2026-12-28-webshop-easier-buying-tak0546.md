# Easier buying in the webshop (Melding: TAK-0546)

## What is there
- V-131: checkout and order use one calculation and show the same cent amount.
- V-016, 075, 076: adding to the cart without leaving the page, one filter form, the offer on a product card.
- V-066, 110, 111, 112: best sellers from real orders, content cache, prepared search index, smaller pictures at upload.
- V-067, 068, 069: EAN in the product feed, edit link to the article itself, question about an order.
- Details in the files `docs/features/webshop-*.md`.

## Choices
- A shipping price incl. VAT that cannot be split exactly in cents is shown as it was already charged: € 10,00 in the settings is € 9,99 on the page and on the order. Solved in TAK-0567.
- "Meest verkocht" counts orders, not pieces, over 180 days, so one large order does not decide the list.
- The search stays in memory with a prepared index; no search engine and no new dependency.
- The first half second after "Toegevoegd" appears, its link ignores a click: the line can move the button away under a double click.

## Not in this PR
- V-077, V-096 and V-098 are outside this melding.

## For the owner
Nothing.
