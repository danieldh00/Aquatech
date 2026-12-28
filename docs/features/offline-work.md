# Offline werken
Work orders, hours and order picking keep working without a connection and are sent when the connection returns.
Where: frontend/src/offline/ (`queue.ts` storage and queue, `werkorders-offline.ts` and `orderpick-offline.ts` what is kept, `pending.ts` sending, `PendingWork.vue` the list, `useDraft.ts` and `DraftNotice.vue` drafts), frontend/public/sw.js
ADR: 0082, 0142
One queue, one list (Melding: TAK-0542): `PendingWork.vue` stands in the shell of the app and of the mobile app, above every screen. It sends what waits on start, on the browser event `online`, on another screen and when the app comes back to the front, and shows "Wacht op verbinding: N" with bookings, picks and counts together. What the server refuses stays in view with the reason and the button Weggooien. The app of the pc loads this code only when something waits.
A screen adds work with `keepBooking` or `keepWork` (`pending.ts`) after a failed save. They answer false when the failure was not the connection or the device has no room: then the screen shows the error and what was typed stays. The key of the failed attempt goes along, so a booking that did arrive is not booked again.
A screen follows its own work through `pending.bookings` (work orders) or `pending.tick` (picks and counts) and reads again after it was sent.
Drafts (Melding: TAK-0542): `useDraft` keeps typed input per user under `aquatech_offline_concept:`; signing out wipes it with the other copies, the queues (`aquatech_wachtrij_`) stay for the same user.
