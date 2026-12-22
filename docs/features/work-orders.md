# Work orders
Work orders with steps, material, other costs and staff; staff register hours and material, upload photos and hand over; the administrator approves Meerwerk and closes the job with the nacalculatie. Also a Urenstaat per period and today's jobs (Vandaag).
Where: frontend/src/views/werkorders/ (WerkordersView, WerkorderView, WorkOrderSourceCard, WorkOrderExtrasCard, WerkorderNacalculatie, ProjectResultatenView, UrenstaatView, VandaagBlok), backend/app/Domains/WorkOrders/
ADR: 0170 (stock, Meerwerk, nacalculatie), 0080, 0081, 0084

New (Melding: TAK-0353): "+ Nieuwe werkorder" (/werkorders/nieuw, also `?offerte=<id>` and `?bestelling=<id>`) starts from an accepted quote, a sales order or empty; the empty one asks a title. A sales order has the button "Werkorder maken"; a second attempt opens the existing one (`POST /api/workorders` with `quote_id` or `order_id`, sources in `/api/workorder-sources/quotes|orders`). An untouched order on account gets the status Via werkorder and hands its material over; any other order is only linked. Work orders carry material (article or loose, with a price), hours and other costs (`data.other_costs`).

Stock: the work order only reserves (larger of planned and registered, plus Meerwerk). Registering and Gereed book nothing off (Melding: TAK-0356).

Meerwerk (Melding: TAK-0354): on the work order and on the Werkbon in the mobile app. The installer adds extra articles and hours and presses "Naar kantoor sturen"; the administrator (right `gegevens.nacalculatie`) sets price and rate and chooses "Goedkeuren, op de factuur", "Terug naar installateur" or "Niet doorberekenen". Approved Meerwerk is on the invoice once, as its own lines. The draft invoice at Gereed waits for the decision.

Nacalculatie (Melding: TAK-0356): right `gegevens.nacalculatie`, module Nacalculatie. Planned next to actual per line, other costs, revenue, costs and margin. A concept follows later registrations; "Definitief maken" (status Gereed, no open Meerwerk) books the actual material off, once, and freezes the cost prices. Correcting afterwards books only the difference. A free-text line can get an article. When an old work order booked too much off, the screen names article and quantity and asks whether it goes back to stock. Finished work orders without a final nacalculatie are open work on Overzicht. `GET|PUT /api/workorders/{id}/costing`, `/costing/preview`, `/costing/finalize`, `/costing.xlsx`.

Resultaat per project (Melding: TAK-0357): finished work orders grouped per quote or order with subtotal and total, filters on period, customer/number and status, Excel; same calculation as the nacalculatie (`GET /api/workorders-results`, `.xlsx`).

From an Installatie quote (Melding: TAK-0361, TAK-0365, TAK-0366, ADR 0172): "Materialen per post" with situation, hours and internal note; "+ Uit voorraad" adds material to a post. Gereed is refused while a post with material has none; the administrator can tick "Geen materiaal nodig". "Ploeg per dag" (right `gegevens.nacalculatie`) says who comes along on which day; the nacalculatie then uses the cost of each person and the travel of the quote. The drawing of the plan is on the work order and on the Werkbon in the mobile app. The printed werkbon leaves material, situation and hours of posts out.

Bewaking check `werkorder-dubbel-afgeboekt` (DoubleBookedStock, read-only, Melding: TAK-0185) names old work orders that Gereed booked off more than planned; book a Correctie on the article.
