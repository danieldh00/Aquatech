# ADR 0157: Merging main products and categories, with permanent shop redirects

**Status:** valid · **Decided by:** the builder, within TAK-0194 (merge article groups) and TAK-0195 (merge categories)

## Why
The earlier automatic grouping made two main products for one product type, and the old webshop had one category per
product type. Cleaning that up by hand (moving every sub-article, re-classifying every article) is not workable, and
deleting pages would give 404s and lose search ranking.

## Decision
- **Merging groups moves, never copies.** The sub-articles keep id, code, stock, prices and history (`SubItemLinks::mergeGroups`);
  only `group_id`, the option value, the order and the category of the group change. The other groups are archived,
  not deleted. The request must list exactly the sub-articles the groups have, so one added meanwhile is never lost.
- **Merging categories deletes the merged ones** (right `beheer`, preview first). Articles and sub-articles get the
  target, subcategories move under the target (levels shift, max five, a name clash refuses), and what hangs on a merged
  category with `on delete cascade` (price factor, discounts, freight, specification attributes) goes with it: the target
  keeps its own rules. The preview counts those rules so the admin sees it first. Not undoable.
- **The shop menu is not edited.** The menu tree places products by name, and a menu category without products is not
  shown, so the shop follows the merge by itself. Editing the draft/published/previous versions of the menu here would
  fight Beheer > Webshop-inhoud.
- **Permanent redirects in one table** `shop_redirects` (tenant, kind `product|groep|categorie`, old slug, new kind and
  slug), written by both merges and read by the shop only where it would otherwise answer 404 (`NativeShopPages`): no
  extra query on a page that exists. A redirect that pointed at a page that now moves is repointed (one step, never a
  chain), and a page that exists again loses its redirect. A merged category without a menu node gets none (the shop
  never showed it); a target without a menu node uses the nearest category above it that has one.

## Rejected
- Deleting the emptied group: loses its history and links. Rewriting the menu content: see above.
