# Website in the Hub (TAK-0635), parts 1 to 5

1. **What is there:** the tables and the self-checking take-over (PR 1395), the public site shown by the Hub with its contact form (PR 1397), the content with one page builder (PR 1398), the photos (where used, alt text, lighter version), the archive and location pages in bulk (PR 1399), the SEO tips, the sitemap choice, the proposals by AI and the settings (PR 1400), and with this PR the figures with their history: visits, Google and Clarity, with the background work for them (part 4). Then the server tasks 0031 and 0032, which take everything over, compare every page and later remove the old containers (part 5). How it works: `docs/features/website.md`.
   The first run on the test server stopped on one page: the same image, with its attributes in another order. The comparison now looks at the file name and the alt text.
2. **Not yet:** the switch itself and the clean-up: `docs/website-overzetten.md`.
3. **Choices:** ADR 0196. A draft is opened on the public site with a signed link that works for one hour. Deleting for good asks for the password and the two-step code, as in the archive of the Hub. The website keeps no AI key, mail connection or accounts of its own: it uses those of the Hub.
4. **For the owner:** nothing now. The switch of the live site and the removal of the old containers wait for the owner.
