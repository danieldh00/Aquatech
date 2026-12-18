# Merge article groups and categories (TAK-0194, TAK-0195)

## Wat er staat
- Artikelen selection bar: "Groepen samenvoegen" (2+ groups). Pick the kept group, order the sub-articles (drag), fix duplicate option values, confirm. Other groups are archived, sub-articles move over (`POST /api/articles/merge-groups`).
- Beheer > Indeling > Categorieën: select categories (or per-row "Samenvoegen"), pick the target, server preview (groups, articles, rules), confirm (`POST /api/articles/categories/merge[/preview]`, admin only).
- Old shop addresses of archived groups and removed categories answer a 301 to the kept page (table `shop_redirects`, migration 0643).

## Wat nog niet
- No undo for a category merge; no "Opheffen" shortcut; no "add another group" from the main product screen.
- Backend tests were written but could not run in the sandbox (composer install blocked); CI is the check.

## Keuzes van de bouwer
- The published shop menu is not edited: an empty menu node disappears from the shop by itself.
- Rules on merged categories (spec attributes, price rules, discounts, freight) go away with them; the preview counts them.
- ADR 0157.

## Handwerk voor de eigenaar
- None.
