# Artikelen samenvoegen en omzetten
Similar loose articles are merged into one article group, and existing articles are converted to the speaking code scheme, keeping stock, history and the old code as an alias.
Where: frontend/src/views/ArtikelenSamenvoegenView.vue, frontend/src/views/ArtikelenOmzettenView.vue, backend/app/Domains/Articles/Merge/MergeSuggestions.php, backend/app/Domains/Articles/ArticleAlias.php
ADR: 0023
Sub-articles under a main product (TAK-0081): the selection bar button "Onder hoofdproduct zetten" and "+ Bestaand artikel toevoegen" on a group link loose articles to a new or existing group, with a variant name per article and a drag order (`articles.sub_sort`, used in the list, detail and webshop feed). Detach and move: "Losmaken"/"Verplaatsen" in the group's sub-article table. Where: frontend/src/components/articles/ArticleToGroupDialog.vue, ArticleSubItems.vue, backend/app/Domains/Articles/SubItems/SubItemLinks.php
Variant values may be up to 200 characters (as long as an article name, TAK-0142); the name proposal follows the style of the existing sub-articles (`proposeVariantNamesLike` in frontend/src/utils/variant-names.ts).
