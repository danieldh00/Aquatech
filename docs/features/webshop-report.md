# Webshop-rapportage
Sales, margin, funnel and missed search terms of the shop per period, with Excel export.
Where: frontend/src/views/webshop/RapportageView.vue, frontend/src/views/webshop/FunnelView.vue, backend/app/Domains/Webshop/Report/, backend/app/Domains/Webshop/Insights/
Purchase value: from the FIFO layers of the shipped pieces. An article without stock keeping has no movements, so its sales, and its returns that are taken back, use the cost price of the article now (purchase price plus freight); without a purchase price the sale counts as "zonder inkoopprijs" (Melding: TAK-0446).
