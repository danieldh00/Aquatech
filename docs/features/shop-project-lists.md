# Projectlijsten (webshop)
Business customers save a cart under a name and note as a project list in Mijn account, read it back with the current customer prices, change, copy and delete it. Only article code and quantity are stored; a gone article shows as "niet leverbaar".
Where: backend/app/Domains/Webshop/ProjectLists/, backend/app/Domains/Webshop/Http/Accounts/ProjectListController.php (`/api/shop/account/project-lists`)
Shop pages (Node storefront, `hub/backend/src/webshop/storefront-project-list*.js`): button "Opslaan als projectlijst" under the cart, Mijn account > Projectlijsten (overview, one list with current prices, add to cart / replace cart, delete). Unavailable lines stay on the list and are skipped when moving to the cart.
Not yet: quote request form with project fields and the Webshop-aanvraag source, quotes in Mijn account with accept (TAK-0044 parts B/C).
