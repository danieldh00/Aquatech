# ADR 0171: Rights that differ per person; purchasing and margins only for Beheerder

Status: accepted (2026-12-22). Melding: TAK-0350. Extends ADR 0168 (rights per domain); replaces its five groups of sensitive
data and the free choice of purchase prices, margins and costing per role.

## Context
Everyone with a role had the same rights, so one picker who also books receipts needed a role of their own. Purchase prices
and margins could be switched on for any role, by accident too. One switch covered both the sales price of an article and the
amounts of a project, so a fitter saw either everything or no article price at all.

## Decision
1. **The role stays the basis; a person has only the differences.** `users.right_changes` (`added` and `removed`, migration
   0655) holds keys of the same catalogue. `Rights::ofPerson` = role + added − removed; a removed right takes the rights that
   need it along, and removing wins. A later change of the role reaches everyone, the differences stay. Changing the role
   asks whether to keep them; an API call without `rights` keeps them.
2. **Beheerder always has every right**, also rights added later. The list is not read from the row, so nothing can
   switch one off: no difference per person, no locked key. Making someone Beheerder clears the differences.
3. **Locked to Beheerder** (`Rights::ADMIN_ONLY`): the domain Inkoop, `gegevens.inkoopprijzen`, `gegevens.marges`,
   `gegevens.nacalculatie` and what needs them (`artikelen.prijzen`). The catalogue refuses them on saving a role or person,
   resolving the rights drops them even when a row still holds them, and migration 0655 removes them from existing roles.
4. **Two switches instead of one**: `gegevens.artikelprijzen` (sales price of a single article) and `gegevens.projectbedragen`
   (contract sum, totals and line amounts of quotes, orders, work orders and invoices, and the hourly rate).
5. **A receipt without a price**: `voorraad.bewerken` books a receipt at the current purchase price. A price sent along to
   the API without the right on purchase prices has no effect. Excel files of an employee have no price or value columns, and an
   import that holds them is refused with a message.

## Consequences
- The template "Inkoper" is gone (little is left of it); "Boekhouding" stays without purchasing, purchase prices and margins.
  Existing roles are never removed.
- Receiving goods needs the domain Voorraad. An own role with only Magazijn can no longer receive.
- Setting article sales prices needs the purchase prices behind them, so it is for Beheerder. Transport orders of a sales
  shipment count as purchasing and are for Beheerder too.
- `GET /api/suppliers` gives an employee with articles or stock the names only, and searches only those.
- The audit log leaves amounts, percentages and factors out for whoever does not see both purchase prices and job amounts,
  and a KPI that counts leaves the amount out of its explanation.
- A report made through the AI connection can no longer be fetched once the rights of its user changed.
- `SensitiveDataTest` walks every GET route as a viewer, as a person with every right that can be given and as a fitter, and
  fails on a purchase price or margin in the answer.

## Rejected
- A copy of the whole rights list per person: a later change of the role would no longer reach that person.
- A role per person: the list of roles grows and nobody sees what differs.
- Hiding the locked rights: "Alleen beheerder" tells why a switch is not there.
