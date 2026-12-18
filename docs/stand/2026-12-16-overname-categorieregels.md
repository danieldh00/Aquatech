# Takeover: category rules on old menu slugs (TAK-0098 part 2)

- Done: price factor, business discount and delivery rule per old webshop menu slug now find their article category (slug of name, else name of the old menu node, else the default tree). Category discounts and delivery rules are taken over after the articles; price factors retry the skipped categories once. Live gets them at the next container start, nothing is overwritten.
- Follows (TAK-0098): AI usage, plan history, audit log, own units, missing stock layer, purchase order documents, backfill of PO line supplier name/note.
