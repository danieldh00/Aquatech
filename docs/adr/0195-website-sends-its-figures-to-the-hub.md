# ADR 0195: The website sends its figures to the Hub

**Status:** accepted, replaced by ADR 0196 on a Hub that shows the website itself · **Date:** 2026-12-31 · **Extends:** ADR 0191 (aanvragen in the Hub) · Melding: TAK-0628

## Context
The figures of aquatechservice.nl (visits, aanvragen, Google) are only in the admin of the website itself. With the plan "one Hub" staff
look in one place. The website has to keep working when the Hub is being updated, and the other way round.

## Decision
1. **The website counts, the Hub shows.** The website sends a finished report for each period every hour
   (`PUT /api/site-figures/aquatechservice`). The Hub repeats no calculation, so both always give the same number.
2. **The website sends, the Hub does not fetch.** It uses the token it already has for its aanvragen, so there is no new secret and no
   new door in the website. That token can write figures but not read them.
3. **Only the last report is kept** (`site_figures`: one row per site and kind). The history stays with the website. Without news for six
   hours the screen says so.
4. **Every field is checked.** What is not in the list is refused, and the path of a page must stay within the website.
5. **No visitor data.** Only totals per day, page and source; the website uses no cookies for this.

## Alternatives
- The Hub reads from the website: a new secret and a new address that gives out figures, and the screen waits for the website.
- Counting again in the Hub: two calculations that can differ.
- An external analytics service: another party, against the decision to make everything ourselves.

## Consequences
- A new figure on the website needs a change on both sides, first in the Hub, because the Hub refuses what it does not know.
