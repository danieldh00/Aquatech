# ADR 0170: Work order material leaves stock only in the final nacalculatie, and Meerwerk needs approval

Status: accepted (2026-12-22), advised option of the builder (ADR 0018). Melding: TAK-0353, TAK-0354, TAK-0356, TAK-0357.
Replaces the stock part of ADR 0080 (usage and Gereed booked stock) and the calculation of ADR 0084 (value at sale price).

## Context
Three moments booked work order material off (a registered line, Gereed, a correction), and registered extra material went
onto the invoice of a quote by itself. A sales order could not become a work order. The same article could be reserved,
booked or invoiced by two documents.

## Decision
One owner per question, across order, work order and nacalculatie:

| Question | Owner |
|---|---|
| Who reserves? | The order, or its work order once it has taken the material over; never both |
| Who books off? | An order: its shipment. A work order: only the final nacalculatie |
| What is invoiced? | The agreement (quote, else sales order, else the lines of the work order) plus approved Meerwerk |

1. **Order to work order.** `work_orders.web_order_id`, one live work order per order (unique index and advisory lock; a
   second attempt returns the existing one). An untouched order on account (new, not picked, printed, shipped, paid or invoiced, not from
   a quote) hands its material over: status `werkorder`, reservation released, the work order reserves. Every place
   that picks, ships, invoices, edits or cancels an order asks for `nieuw`, so all of them stop. Any other order is only
   linked: customer and address are copied, material and invoice stay with the order. Material registered on the work order
   counts there only beyond what the order (or an order of the same quote) delivers: for the reservation, the nacalculatie
   and the invoice. Cancelling or deleting the work order gives
   the order back (`nieuw`, reserves what is free); refused while an invoice of the work order counts.
   The order keeps `werkorder` when the job is finished; it counts as closed (erasing, guest retention, archive) once its work
   order is Gereed or gone (`WebOrder::unfinished()` / `finished()`).
2. **Reservation.** Per article: the larger of planned and registered, plus Meerwerk, minus what is already booked off.
   It stays through registering, Gereed and a concept nacalculatie, and ends with the final one, cancelling or deleting.
3. **Booking off.** Making the nacalculatie final locks the work order and its articles and books, per article,
   `actual - already booked` (source `nacalculatie:<number>`). "Already booked" is minus the sum of every stock movement
   of the work order, so a repeat books nothing, a correction books only the difference, and work orders that booked by
   registration or Gereed before this change are not booked twice.
4. **Nacalculatie** (`work_order_costings`). No row or a concept: planned, registered, Meerwerk and other costs are read live
   and only the changes of the administrator are stored, so an untouched line follows a later registration. What the administrator saw has a fingerprint (`basis`); hours or material
   registered after the screen was opened give 409 `costing_changed` instead of counting as "not used". Final: the lines are frozen
   with the cost price of that moment. After final nobody registers on the work order; the administrator corrects in the
   nacalculatie. Next to a sales order of the same quote only the labour and the deposit deducted here
   count as revenue, and the other quote lines are no cost here. It is never the basis of an invoice. Requires status Gereed and no open Meerwerk.
5. **Meerwerk** (`work_order_extras`): `concept`, `verstuurd`, then `goedgekeurd` or `niet_doorberekend` (the decision `opslaan` changes a price without deciding). The article price
   is that of the customer (Prijsafspraken). Hours carry no rate until the administrator decides, so nothing has to be hidden. A line remembers its
   invoice (`invoice_id`): it is billed once; deleting the draft or crediting the invoice frees it. The automatic draft at Gereed waits
   for the decision. Approved after the invoice was made (on the work order or on its quote): a separate draft with only the Meerwerk (source `meerwerk`).
6. **Invoice without a quote or order**: registered material, else planned, at the price on the line, else the sale price; hours;
   other costs; approved Meerwerk. On a quote or order the other costs count in the nacalculatie only, and registered
   extra material is not billed: that is Meerwerk.
7. **Result per project** counts work orders by `completed_at` (the day they became Gereed; existing ones: the last change) and uses the same calculation per work order as the nacalculatie (one loader), so figures cannot differ.
8. **Rights.** Deciding, the nacalculatie and the result: `gegevens.nacalculatie`. Project amounts are fields
   `*_cents`, removed by the server; `article_price_cents` and `article_amount_cents` are article prices and stay visible.
   Whoever cannot see a price cannot change it either: the server keeps the stored value. A quote
   that also became a sales order gives a labour-only work order: its material belongs to the order.

## Additions (2026-12-23, Melding: TAK-0390, TAK-0403, TAK-0404)
- "Live" in point 1 means not deleted and not cancelled, for orders and for quotes (migration 0664). A cancelled work order
  stays readable and no longer blocks a new one.
- An order that already has a shipment that is not cancelled does not hand its material over; it is only linked. An order
  with status `werkorder` gets no shipment.
- With approved Meerwerk on the invoice, a fixed discount of the quote is written as its own lines per VAT rate of the
  agreement, so it never lowers the Meerwerk.
- Material on the work order that the sales order delivers is not billed again; a credited deposit no longer
  lowers the revenue in the nacalculatie.
- Marge per eigen uur = (margin + cost of the own hours) / own hours, over the projects that have own hours. Whose hours
  they are is a setting of the tenant, not a role.

## Additions (2026-12-23, Melding: TAK-0422)
- A quote line below zero is a discount: it lowers the revenue and is never a cost line in the nacalculatie.
- Meerwerk the administrator adds is approved at once, but after the invoice it is billed only on "Goedkeuren, op de factuur":
  the screen adds quantity 1 and the real quantity and price follow. It joins the open
  Meerwerk draft; a draft with a discount of the office is left alone and a new one is made.
- After a restore from a backup the state of the order decides: a live work order takes the material again when it still can,
  otherwise the order keeps it. What was booked off or invoiced is never given back.
- The expected revenue is computed without the locks and refusals of invoicing: a quote that cannot be invoiced now still says
  what it brings in.

## Additions (2026-12-28, Melding: TAK-0528)
- Meerwerk hours, whatever was decided about them, are part of the booked day: they come off the booked hours (never off travel)
  in the nacalculatie, and off "Arbeid (geboekte uren)" when the work order bills its booked hours. The Meerwerk line itself stays.
- Once hours are booked, a planned labour line without bookings counts as 0 with a warning: those hours are usually booked under
  another name or as work. Without any booking the actual hours of the steps count, else the planned ones.
- Registrations that add up to less than zero are returns of the planned material: planned plus registered, never below zero.
- A finished work order that still reserves stock cannot be archived. Not tested on "nacalculatie final": work orders that
  booked at Gereed before this ADR never get one. A missing invoice does not block: it may be billed elsewhere or for free.

## Consequences
- Stock on hand is higher than what lies on the shelf until the nacalculatie is final; "free" stock is right all the time.
  A stock count knows this difference (ADR 0180).
  The dashboard lists finished work orders without a final nacalculatie.
- A work order that booked too much off before (registration or Gereed) would get that back when made final, also when it was
  corrected by hand meanwhile. So making final refuses (409 `costing_returns`) until the administrator chooses per article: back
  in stock, or leave the stock as it is. The screen names article and quantity and proposes to leave it when a correction or
  count was booked for the article since. Leaving it books the return and an equal correction without the work order.
- The old comparison at sale prices is gone; planned next to actual is now in quantities and cost.
