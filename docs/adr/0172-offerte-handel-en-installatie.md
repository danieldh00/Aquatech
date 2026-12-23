# ADR 0172: Quote kinds Handel and Installatie, with installation posts

Status: accepted (2026-12-22). Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364, TAK-0365, TAK-0366. Builds on ADR 0070 (quotes),
0129 (quote to order), 0150 (Prijsafspraken) and 0170 (work orders and nacalculatie).

## Context
One kind of quote served both a box of fittings and a complete installation. The customer saw every article and the hours, the
hours were typed by hand, travel was a fixed call-out fee, and an accepted quote could end up half on an order and half on a
work order.

## Decision
1. **A quote has a kind.** `quotes.kind` is `handel` or `installatie`; the customer card holds the default (`customers.quote_kind`).
   Handel has article lines and shipping only and becomes a sales order. Installatie also has labour and posts and becomes a work
   order. Orders, work orders and invoices do not store a kind: it follows from the quote, or else from the document itself.
   A quote from before this change that already has an order may still convert the rest.
2. **A post is one ordinary quote line** (section `post`, or `arbeid` for a labour post): quantity 1, price = its amount. What is
   behind it is jsonb on that line (`quote_lines.installation`): parts (article, cost, work), hours, situation, notes. So totals,
   VAT per rate, PDF, invoice, deposit and public page need no knowledge of posts, and cannot leak what is behind them.
   There is no table for parts or templates: nothing queries them on their own.
3. **The calculation is one class** (`InstallationCalculator`), run on every save and preview. Hours are counted once: a part in its
   post, a material line in the labour post that links it, else in a line "Arbeid" the quote makes itself. Minutes and quantities are whole hundredths, money whole cents.
   Expected hours, a post amount and a price that were typed stay; everything else follows its source.
4. **Installation time has one source**: the article, else its article group, else the deepest category with a time
   (`InstallationTimes`). No time is "unknown", never zero, and is counted as missing.
5. **The surcharge of Prijsafspraken counts on Installatie only.** On Handel a percentage above zero is skipped and the next level
   decides; discounts and net prices are unchanged. Orders and the webshop are not touched.
6. **Travel** is spread over the regular lines, a separate line, or not charged. Spreading raises the total by exactly the travel
   amount after discounts; the price before travel is kept in `base_unit_price_cents`. A rounding difference goes to a line with
   quantity 1; only a quote without any such line can differ by some cents.
7. **The crew never changes the price.** It is a separate block (`own_crew`) with its own result, visible and changeable for whoever
   has `gegevens.nacalculatie` (Beheerder), enforced in the API. The work order shows everyone who comes along on which day, for
   the planning, without rate, pace or amount.
8. **A plan gives parts, not lines.** Material and work of a plan wait in "Nog in te delen" (`installation.unplaced`), outside every
   total. "Bijwerken uit plan" compares with the quantities of the last take-over and moves only the difference. Work that has its
   time on an article is left out of the plan, so hours never count twice. A changed sent quote goes back to concept.

## Consequences
- Migration 0657 gives existing quotes a kind: Installatie with a plan, labour, a free line or a live work order, else Handel.
- An accepted Handel quote makes an order automatically also with a discount; an Installatie quote never makes an order.
- The AI tool `plan_omzetten` makes a quote with a total of 0 until the parts are placed.
- Choice fields in templates (built with TAK-0367) fit in the same shape: a part gets the row and choice it belongs to, a template the list
  of choices. No migration needed.

## Rejected
- Tables for posts, parts and templates: a second store of the same quote, with its own rights, copy, export and restore code.
- A kind column on orders, work orders and invoices: it could differ from the quote.

## Amendment 2026-12-23 (Melding: TAK-0410)

What is behind a post stays internal, with one exception that staff switch on per post: "Inhoud tonen aan klant". The customer then reads quantity, unit and name of the articles. Prices, times, rates, machine costs and notes stay internal. `Installation/PostContents` decides this for every document, so no document filters on its own. The rows are part of the version hash of the quote: what the customer signed is what was shown.
