# ADR 0180: A stock count knows the goods that are off the shelf but not booked

Status: accepted (2026-12-28), advised option of the builder (ADR 0018). Melding: TAK-0520. Adds to ADR 0030 and ADR 0170.

## Context
Material of a job leaves the stock at the final nacalculatie, goods of an order at the shipment. In between the shelf holds less than the
stock says. A counter counts the shelf, so closing the count booked those goods off as missing, and the nacalculatie or the shipment booked
them off again. A closed year count cannot be done again for the same year.

## Decision
1. **Difference = counted + off the shelf - expected at the moment of counting.** The counter stays blind and counts what lies there.
2. **Jobs are certain.** Per work order: registered material (or the plan, when the work order is Gereed and nothing was registered) minus what a
   sales order next to it delivers, plus Meerwerk, minus what it booked off already. A line counts when it was registered before the count, or later
   with an earlier day of use. A line with the day of the count itself, registered after it, was still on the shelf. A work order
   that was Gereed at the count with only a plan had its material already: what is registered afterwards, on any day, replaces the plan.
   Material brought back after the count was off the shelf at the count, so it still counts.
3. **An order in picking only explains a shortage.** The server does not know how many pieces the picker has, so the ordered quantity is the most
   that can be off the shelf, and it never makes the stock higher. The first shipment after
   "Picken starten" ends the round: the rest of the order is not off the shelf. What was shipped before "Picken starten" (an order opened again
   for added lines) belongs to an earlier round and is left out of the quantity.
4. **A composed product** that still has to be made counts for its parts (ADR 0174).
5. **Stored per line** (`stock_count_lines.off_shelf`, per work order or order) when it is counted, and fixed at closing. A job that is cancelled or an order
   whose picking is cancelled between counting and closing keeps what was stored: the goods were gone when the shelf was counted.
6. **Lines not counted**: "Tellen als 0" keeps what is off the shelf in the books, "ongewijzigd" books nothing.

## Consequences
- After closing the stock is higher than the shelf by exactly what jobs and orders still book off.
- Material that is taken but registered only after closing is still booked off twice; the closing dialog says to register first.
- A work order that is set back from Gereed between counting and closing, with only a plan, no longer counts: count the article again.
- An order that is picked without "Picken starten", or whose shipment still waits on an offline device, is not known to the server.
- The same rule holds for a count outside the count screen: "Voorraad boeken" and "Mutatie boeken" with kind Telling, the Excel count import and
  "Voorraad klopte niet" of a picker (Melding: TAK-0548). There is no frozen list there, so such a count applies at the moment of booking.
- A line that was counted and afterwards set to a counted quantity in one of those ways books nothing at closing (Melding: TAK-0530). An ordinary
  correction stays a movement.
