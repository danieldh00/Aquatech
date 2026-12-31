# Lead time as a range and several images per article (TAK-0633, TAK-0634)

- Done (TAK-0633): "Levertijd bij nalevering" takes one number or a range in working days; every lead time in the shop, mails and packing slips reads the same, with an explanation behind a "?" that is set once in Beheer > Webshop > Verzenden. Migration 0692.
- Done (TAK-0634): up to 20 images per article with one main image; the product page shows them all; a sub-article without its own images follows its main product. Migration 0693.
- Choice: numbers that were calendar days at a delivery method are now read as working days; nothing is converted. No date is worked out from a lead time, so holidays play no part.
- Choice: the migration removes only copies at sub-articles that are still the same picture as the main image of the main product. An older, different picture counts as the sub-article's own.
- Choice: "Bulk bewerken" adds its image as the main image instead of replacing one.
- Not done: import of photos from the old WordPress shop; there is no such import. Filling a new Hub copies every image.
- Owner: check the lead times at Beheer > Webshop > Verzenden once.
