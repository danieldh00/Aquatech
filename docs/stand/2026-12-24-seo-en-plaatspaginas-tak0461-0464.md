# SEO of articles and place pages (TAK-0461, TAK-0462, TAK-0463, TAK-0464)

**Done**
- The price fields in the category filter of the shop stay inside their form.
- Title, description and brand for search engines of an article reach its page in the shop, the JSON-LD and the product feed.
- The article page lists SEO suggestions and an example of the search result; the AI proposal also covers title, brand and product text. Main products have the card too.
- Place pages from one template, added and published several at once (ADR 0178).

**Choices**
- The AI proposal no longer fills the description by itself: every proposal needs "Overnemen".
- A place with too little own text is live for visitors but has noindex and is not in the sitemap.
- The guides of TAK-0403, TAK-0407 and TAK-0457 are removed: they are released.

**Not in this PR**
- A filter on missing SEO fields in the list of articles, and proposals for many articles at once.
- Redirects from the addresses of the old sites.

**Work for the owner**
- Texts of at least 80 words per place.
- None on the server: the address /beregening/ is in the image of the web server.
