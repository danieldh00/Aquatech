# ADR 0176: Payment moments, instalments per quote

Status: accepted (2026-12-23). Melding: TAK-0402. Builds on ADR 0053 (payment reminders), 0070 (quotes), 0172 (Handel and Installatie)
and 0175 (mails per kind).

## Context
A quote had one deposit at most, and the customer read it on the quote. An installation is paid in parts: at the acceptance, when the
work starts, after delivery. Who asks what and when was kept outside the app.

## Decision
1. **A plan is a copy on the quote.** `quote_instalments` holds the rows (percentage, moment, description, events); the
   schedules in the setting `paymentSchedules` are only the start. Changing a schedule never changes a quote. Together the rows are
   exactly 100%; the last one takes the rounding.
2. **Internal.** The plan is not on the PDF, the online quote or in the portal, and not in `QuoteBook::version`, so a change never asks the
   customer to accept again.
3. **Every instalment is a deposit invoice, the last one is the final invoice.** `QuoteDeposits` already takes all deposit invoices off the
   final one per VAT rate, so revenue and VAT stay right. A last instalment that is asked before the job is done is a deposit
   invoice too; the final invoice then settles at zero.
4. **Never more than the quote.** An instalment asks at most what is left after the invoices of the quote and its sales orders. The VAT
   is counted from the start of the plan, so all instalments together have the VAT of the quote to the cent. The limit also holds per VAT
   rate: what a sales order already billed on one rate moves the instalment to the rates that have room.
5. **Moments follow what already happens** (`InstalmentMoments`): acceptance, planned date and status of the work order, sales orders, or a
   date. An own moment never comes by itself; someone presses the button on the quote.
6. **Mailing is an event of the instalment.** In the supplied schedules only the instalment at the acceptance mails itself; the others are
   prepared as a draft, with a notice and a line in the open tasks. The final invoice is never mailed by itself. The part
   `aanbetaling-automatisch` still switches automatic sending off.
7. **The status is derived** from the invoice of the instalment and never stored.
8. **The old deposit stays for old quotes.** A quote with a deposit keeps it until someone chooses a schedule. No default schedule is
   set, so nothing changes until someone chooses one in Beheer.

## Consequences
- An instalment invoice cannot become final when the customer was already asked the whole quote, for example by a sales order that shipped
  while the instalment was still a draft (`InstalmentPlans::asksTooMuch`).
- A sales order that is paid up front asks everything that is left at once; later instalments then have nothing to ask.
- The final invoice waits while Meerwerk of the job is undecided. The setting "conceptfactuur bij Gereed" does not hold back a plan.
- With a later last instalment (for example a date) finishing the work order makes no final invoice; the round does it when its moment comes. When that
  instalment was asked and its draft was removed or its invoice credited, finishing the job makes the final invoice again.
- A draft quote may have an instalment "Op datum" without a date; sharing, sending and accepting it is refused until the date is there.
- An instalment is handled once. A draft that someone removes comes back only with the button.
- An instalment with a reminder of its own skips the first general reminder step; the later general steps stay.
- Reminder days are now counted as plain dates. Before, every general reminder went out a day late.
- With 21% VAT some totals of an invoice in prices excl. VAT do not exist (€ 55,97 gives € 67,72, € 55,98 gives € 67,74). An
  instalment then moves one cent per VAT rate, so all invoices together are exactly the quote. The screen shows the asked amount.
  A final invoice that differs from the quote (other hours or material, a discount) can still round by a cent.
- In an own schedule "Bij akkoord" gets the automatic mail as a start; it can be removed.
