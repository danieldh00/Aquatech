# ADR 0150: Prijsafspraken (price groups and custom agreements for business customers)

**Status:** accepted · **Date:** 2026-12-16 · **Extends:** ADR 0045 (business prices in the shop), ADR 0122 (business discounts per category) · Melding: TAK-0043

ADR block 0150-0154 is reserved for the Prijsafspraken thread.

## Context
Business customers had three loose price levers: one discount per category for every business customer
(`shop_category_discounts`), one wholesale discount per customer (`customers.wholesale_discount_bp`) and an own
business price per article (`articles.business_price_cents`). There were no standard groups (small installer, large
installer, wholesaler), no surcharges, and no agreements per customer on a category or article.

## Decision
- **Data** (migration 0549): `price_groups` (name unique per organization, case-insensitive), `price_group_rules`
  (group x category, signed `adjustment_bp`: -1500 = 15% discount, +1000 = 10% surcharge, 0 = explicitly nothing,
  bounds -90% .. +100%), `customer_price_agreements` (per customer exactly one target, category or article; kind
  `korting`/`opslag` in basis points or `netto` = fixed net price in cents, net only on an article; `project`,
  `valid_until` inclusive in Europe/Amsterdam, `note`), `customers.price_group_id` (delete group = NULL; the screen asks
  where customers move first) and `articles.no_customer_discount` ("Geen klantkorting").
- **One resolver** in `App\Domains\PriceAgreements`: `PriceAgreementDirectory::rulesFor()` loads a customer's rules in
  three queries, `CustomerPriceRules::resolve()` picks the winning rule, `Resolution::settle()` gives the price. Every
  place that prices for a business customer (webshop, quotes, orders, `prijs_voor_klant`) goes through it.
- **Priority**, most specific wins, rules never add up:
  customer+article > customer+category (deepest) > own business price of the article > price group+category (deepest)
  > normal price. The own business price stays and counts as an article exception for every business customer
  (request point 9), placed below the customer's own agreements and above the group.
- **Inheritance**: per level the deepest category with a value wins; a sub-category without a row inherits its parent.
- **"Geen klantkorting"**: a percentage discount of a category rule (customer or group) is skipped and the next level
  is tried; a surcharge still applies; an article agreement and the own business price always apply.
- **Settling**: a price above the gross price (a surcharge, or a net price above gross) is paid as is: no promo safety
  net, no wholesale tier. Otherwise the lowest of rule price, private promo price (TAK-0013) and tier price wins.
- **Packagings**: a percentage applies to the gross price of the packaging; a net price is per base unit x factor.
- **Private customers and guests** never get Prijsafspraken (out of scope).
- **Surcharge invisible**: customer-facing output (shop, documents, mails) shows only the final price, never a list
  price, percentage, promo badge or struck-through price when the settled price is a surcharge. Only staff screens show
  the source.

## Slices
1. Tables, models, resolver, tests (this ADR's first PR; nothing reads it yet).
2. Beheer > Prijsafspraken: groups (add, rename, delete with move-to) and the category matrix.
3. Customer card block: price group, custom agreements, check table (gross, customer price, source, margin).
4. Switch-over: `ShopPricer`, quotes, orders and `prijs_voor_klant` use the resolver; data conversion (below);
   the old Zakelijke kortingen screen goes away.
5. Klanten > Nieuwe aanmeldingen; VIES result is shown, staff places every sign-up (Basis proposed). A valid VAT number alone never grants business prices (security review of part 5: VAT numbers are public).

## Data conversion (slice 4)
- Every organization gets the default groups Basis, Installateur S, Installateur M, Installateur L, Groothandel.
- `shop_category_discounts` become the rules of group Basis (as negative basis points); every business customer
  without wholesale discount gets group Basis, so nobody's price changes.
- A wholesale customer with discount X gets a group per distinct X: "Groothandel" when there is only one X, otherwise
  "Groothandel X%", with -X on every main category plus the Basis category discounts that are larger than X (the old
  rule was the highest of tier, customer and category).
- `business_price_cents` stays as is (article exception).

## Consequences
- The old category discounts and wholesale discount keep working until slice 4; both models live side by side until
  then.
- Tests: `CustomerPriceRulesTest` (pure rules with the request's examples), `PriceAgreementDirectoryTest` (loading,
  validity, database guards).
