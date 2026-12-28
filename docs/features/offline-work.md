# Offline werken
Work orders, hours and order picking keep working without a connection and are sent when the connection returns.
Where: frontend/src/offline/, frontend/public/sw.js, frontend/src/views/orderpick/useOrderpickQueue.ts
ADR: 0082, 0142
Bookings the server refuses stay in view with the reason on Vandaag and on the start screen of the mobile app (`QueuedBookings.vue`), which also send what waits (Melding: TAK-0534).
