# Fitter on the phone and stock that adds up (Melding: TAK-0542, TAK-0543)

## What is there
- TAK-0542: improvements V-133, 004, 005, 006 and 053. Details in `docs/features/offline-work.md` and `mobile-app.md`.
- TAK-0543: improvements V-002, 003, 061, 062, 064 and 108. Details in `docs/features/stock-overview.md`, `backorders.md`, `stock-count.md` and `monitoring.md`.

## Choices
- One list "Wacht op verbinding" above every screen, instead of a card per screen. What the server refused stays there until somebody throws it away.
- When a phone has no room to keep a booking, the booking fails with an error and stays typed. Before, it was lost without a message.
- A Werkbon cannot be closed while a booking of it still waits.
- A drawn signature and photos are not kept in a draft: they belong to the moment of closing.
- Signing out wipes drafts, but not the bookings that wait: those are work, and only the same user sees and sends them.
- The daily stock check only reports. It never corrects, because the right correction depends on the cause.

## For the owner
Nothing.
