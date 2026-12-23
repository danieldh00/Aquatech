# Voorraad
Stock levels per article with reserved and available quantity, minimum and location, manual bookings, the list of reservations (Gereserveerd) and every movement (Mutaties) with Excel export.
Where: frontend/src/views/voorraad/VoorraadView.vue, frontend/src/views/voorraad/GereserveerdView.vue, frontend/src/views/voorraad/MutatiesView.vue, backend/app/Domains/Stock/, backend/app/Domains/Stock/Reservations.php
ADR: 0030, 0032
Articles with "Voorraad bijhouden" off (TAK-0389) are never short: they are not reserved or booked, so an order with them can be placed, picked and shipped. A booking or assembly by hand carries an optional `client_id`; the same key books once, also when the first answer was lost.
