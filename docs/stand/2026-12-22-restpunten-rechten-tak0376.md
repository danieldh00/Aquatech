# Rights leftovers from the release review (TAK-0376)

## What is there
- Quotes: the address of the customer link only for `offertes.versturen`, in every staff answer (`QuoteAccess::payload`).
- Document chain: a sales shipment shows with `verkooporders.inzien` or `inkoop.inzien` (`DocumentChain::mayOpen`).
- Packagings: a user without `artikelen.prijzen` keeps the stored prices when a code changes.

## Choices of the builder
- `share.active` and the view count stay visible to read-only users; only the address is hidden.
- A stored packaging gives its prices to one row only: a new packaging under a code that was just given up starts without prices.
- An unknown packaging id is not an error but falls back to the code, because every save gives the packagings new ids.

## Manual work for the owner
- None.
