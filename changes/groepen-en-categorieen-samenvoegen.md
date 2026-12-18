---
titel: Hoofdproducten en categorieën samenvoegen
---

## Nieuws
- [voorraad] Twee of meer hoofdproducten kies je in de artikellijst en voeg je samen met "Groepen samenvoegen": je kiest welk hoofdproduct blijft, ziet alle subartikelen met hun optiewaarde, sleept ze in de gewenste volgorde en moet dubbele waarden eerst aanpassen. De andere hoofdproducten worden gearchiveerd en hun webshopadres stuurt door.
- [beheer] In Artikelen > Indeling vink je categorieën aan en voeg je ze samen in één categorie ("Samenvoegen…"). Artikelen en onderliggende categorieën gaan mee, de lege categorieën verdwijnen en hun webshopadres stuurt door naar de gekozen categorie.

## Changelog
- Melding: TAK-0194, TAK-0195.
- `POST /api/articles/merge-groups` (right `voorraad`, `MergeGroupsController`/`MergeGroupsRequest`, `SubItemLinks::mergeGroups`): sub-articles of the chosen groups go under the group that stays, in the given order with an option value each (case-insensitive unique, a list that differs from the groups' real sub-articles is refused); the other groups are archived. Id, code, stock, prices and history of the sub-articles stay.
- `POST /api/articles/categories/merge/preview` and `/merge` (right `beheer`, `CategoryMerge`): articles and sub-articles move to the target, subcategories of a merged category move under it (levels shift, max five, a name already under the target refuses), merged categories are deleted (rules that hang on them cascade: price factor, discounts, freight, specification attributes; the preview counts them). The target cannot be (inside) a merged category and must be level 2 or deeper when articles move.
- Migration 0643 `shop_redirects` and `ShopRedirects`: merged groups and categories get a permanent redirect (301) from their old shop address (`/product/…`, `/groep/…`, `/categorie/…`) to the page that replaced them; `NativeShopPages` answers it where it used to answer 404. Redirects that pointed at a page that now moves are repointed.
- Frontend: `ArticleGroupsMergeDialog` (selection bar), `CategoryMergeDialog` and a checkbox column in `IndelingView`.
