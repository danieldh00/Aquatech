# Merge another main article from "+ Bestaand artikel toevoegen"

## Wat er staat
- The dialog "+ Bestaand artikel toevoegen" on a main article (card Subartikelen) has a second search "Ander hoofdartikel samenvoegen". Choosing a main article opens the existing "Groepen samenvoegen" dialog (TAK-0194) with both groups, the open one preselected to stay. All sub-articles move under it in the chosen order; the other group is archived and its shop URL redirects (301).
- Reuses `ArticleGroupsMergeDialog`, `mergeGroups` API and `SubItemLinks::mergeGroups`; no backend change.

## Wat nog niet
- Picking one single sub-article of another group in this dialog is not added: "Verplaatsen" per row on the other group already does that.

## Handwerk voor de eigenaar
- None.
