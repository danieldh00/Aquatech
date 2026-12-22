# ADR 0168: Rights per domain with levels and separate sensitive data

Status: accepted (2026-12-22). Decision of Daniël, 2026-12-22 (Melding: TAK-0338), option A of the design.
Extends ADR 0020 (roles as rows with a list of rights).

## Context
The flat list of about 25 rights was too coarse. `voorraad` covered articles, stock, purchasing and suppliers at once,
nothing separated viewing from editing, every article answer held cost price and margin, and 58 routes (webshop orders,
returns, content, settings) needed `beheer`.

## Decision
1. **Keys stay strings in `roles.rights`; no new table.** The catalogue `Team\Rights` builds them from 16 domains:
   `<domain>.inzien|bewerken|volledig`, extra actions (`voorraad.correctie`), `gegevens.<group>`, `mobiel.<domain>`.
   A higher level brings the lower one through the existing `needs`. Users and roles stay with the fixed role Beheerder.
2. **The method decides the level.** `right:<domain>` asks `inzien` for reading and `bewerken` for writing, so a
   new write route is never open to a viewer by accident. Deleting and heavy actions add `volledig` or an action.
   `RouteRightsTest` enforces a minimum on every write route.
3. **Sensitive data is left out on the server**, in five groups: purchase prices, margins, costing
   and profit (brings the first two), sales amounts, customer contact details. `HideSensitiveFields` removes the fields from every JSON answer by name (`Team\SensitiveData`);
   exports, PDFs and MCP tools do it themselves. A field that is left out is absent, not null or zero.
   Whoever edits a record must see all its fields (`DATA_NEEDS`), otherwise saving would wipe what was hidden.
4. **Lossless conversion.** Migration 0653 gives each old right the full level of the domains it covered, with
   the data it showed. A role never loses access; narrowing is up to the administrator. A picker gets no more than
   before: no orders, stock levels or contact details outside the pick screens. Paying money back needs
   `verkooporders.terugbetalen` on every path, also while completing a return; the timeline and purging of plans need
   `plannen.alle` next to `plannen.volledig`.
5. **Screens follow the same keys.** Without `bewerken` a screen is read-only (`UiEditArea`), columns with hidden data
   disappear, and Beheer shows only the entries a role may open.
6. **2FA** is mandatory with `beheer`, `instellingen.*` and `systeem.*`. The mail account (Microsoft 365) stays with `beheer`:
   whoever controls the mailbox can read the link with which a new administrator sets a password.

## Consequences
- Old roles with `voorraad` also get Beheer > Artikelen: locaties and specificaties, because those are part of Volledig.
- An old role with both `offertes` and `voorraad` now sees the margin on a quote; it already saw the cost prices behind it.
- Margin without cost price makes the cost price derivable from the sales price. Allowed (template Verkoop), but a
  conscious choice of the administrator.
- Customer logins and price groups on a customer stay with Beheerder; price agreements belong to Instellingen.
- A viewer cannot use previews that go through a POST route (mail and document layout).
- Restoring a backup stays with Beheerder, also for a role with Systeem Volledig.

## Rejected
- A table with rights per role and domain: more joins and a second source of truth, without a benefit.
- Rights per field beyond these groups: no one can keep an overview of that.
- Options B (tabs per domain) and C (wizard): less overview on one page.
