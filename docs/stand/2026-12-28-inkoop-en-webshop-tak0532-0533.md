# Purchasing and webshop (TAK-0532, TAK-0533)

**Done**
- TAK-0532: the audit findings for purchasing. Supplier prices follow receipts and invoices, documents in packs count as pieces, direct deliveries can be finished, AIS arrivals only count for the right port.
- TAK-0533: the audit findings D-055, D-072, D-081, D-083, D-084, D-105, D-110, D-111, D-134, D-135, D-145, D-146, D-147, D-148 and D-149, plus article codes in small letters in the cart and the manual order.

**Choices**
- A line with price 0 changes no price; a receipt in packs leaves the loose price alone; a newer price list wins from a receipt of an older order.
- *Geleverd bij klant* finishes an order without stock or cost price.
- A draft of a page keeps what is not finished; the shop and the preview clean the page on reading.
- A changed address in Mijn profiel is refused when it is on the card of another customer.
- The wholesale list is only searched and paged on the server above 200 articles; typed quantities of other pages stay in the browser tab.
- A small picture that is not made yet is answered with the picture itself, kept for a day.

**Not done**
- With thousands of articles a search still reads the whole catalogue (about 60 MB with 10,000 articles). That fits in the container; a search index in the database is a separate step.

**Work for the owner**
- None.
