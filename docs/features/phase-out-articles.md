# Uitlopend artikel
An article marked "Uitlopend" is sold until it is gone, never bought again, and goes to the archive by itself; when stock comes back, so does the article.
Where: backend/app/Domains/Stock/PhaseOut.php, backend/app/Domains/Stock/PhaseOutLimit.php, backend/app/Domains/Articles/Http/PhaseOutFacts.php, frontend/src/components/articles/ArticleBasisCard.vue
ADR: 0187
Melding: TAK-0589
- Checkbox "Uitlopend" in the block Basis (each sub-article its own, packagings follow), also in "Bulk bewerken"; filter "Alleen uitlopend" in the list. Ticking without stock asks first, because it goes to the archive at once. It warns about open purchase orders and composed products.
- Purchasing: not in the purchase proposal, not in automatic purchase orders, not in "Laten leveren door leverancier". Adding it to a purchase order by hand asks first.
- Reusable: `PhaseOutLimit` refuses more than is free, for shop orders, staff orders, changes to an order and quotes (`phase_out_short`). Work orders and loose invoices are not limited.
- Shop: "· Uitlopend" behind the stock line on the product page and the cards, no delivery time and no stock alert. "Niet leverbaar" stays blocked. Gone: 301 to the main product or the category.
- `PhaseOut::later()` belongs after every change in stock or reservations; it settles once after the commit. The schedule repeats it every fifteen minutes.
- A part of an active composed product stays until it is replaced there; the dashboard shows it as a task.
