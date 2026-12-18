# Projectlijsten (webshop)
Business customers save a cart under a name and note as a project list in Mijn account, read it back with the current customer prices, change, copy and delete it. Only article code and quantity are stored; a gone article shows as "niet leverbaar".
Where: backend/app/Domains/Webshop/ProjectLists/, backend/app/Domains/Webshop/Http/Accounts/ProjectListController.php (`/api/shop/account/project-lists`)
Shop pages (Node storefront, `hub/backend/src/webshop/storefront-project-list*.js`): button "Opslaan als projectlijst" under the cart, Mijn account > Projectlijsten (overview, one list with current prices, add to cart / replace cart, delete). Unavailable lines stay on the list and are skipped when moving to the cart.
Quote request form with project fields: see webshop-quote-request.md. Not yet: employee quote flow in Verkoop > Offertes (start value, margin, send/reject) and quotes in Mijn account with "Akkoord, bestellen" (TAK-0044 part C).
