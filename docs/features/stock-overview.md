# Voorraad
Stock levels per article with reserved and available quantity, minimum and location, manual bookings, the list of reservations (Gereserveerd) and every movement (Mutaties) with Excel export.
Where: frontend/src/views/voorraad/VoorraadView.vue, frontend/src/views/voorraad/GereserveerdView.vue, frontend/src/views/voorraad/MutatiesView.vue, backend/app/Domains/Stock/, backend/app/Domains/Stock/Reservations.php
ADR: 0030, 0032
Articles with "Voorraad bijhouden" off (TAK-0389) are never short: they are not reserved or booked, so an order with them can be placed, picked and shipped. A booking or assembly by hand carries an optional `client_id`; the same key books once, also when the first answer was lost.
Stock on a date (Melding: TAK-0543): "Stand op" shows quantity and value at the end of a chosen day, also in the Excel export (`StockOnDate.php`, computed back from the movements). Reserved and available are only known for now.
Gereserveerd can be searched by article, and names the order or work order with a link; the customer only with the right to see those documents (`ReservationOwners.php`). Mutaties names the document behind a movement (`MovementDocuments.php`) and can show one article (`?artikel=<id>`).
Every day Bewaking compares the stock with its movements, its purchase layers and the reservations of closed documents (`StockConsistency.php`). It only reports, it never corrects.
