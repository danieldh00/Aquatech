---
titel: Ander hoofdartikel samenvoegen via "Bestaand artikel toevoegen"
---

## Nieuws
- [voorraad] Staan subartikelen verdeeld over twee hoofdartikelen? Open het hoofdartikel dat moet blijven, klik bij Subartikelen op "+ Bestaand artikel toevoegen" en kies onder "Ander hoofdartikel samenvoegen" het andere hoofdartikel. Je zet de volgorde en optiewaarden in één scherm; het andere hoofdartikel wordt gearchiveerd en zijn webshopadres stuurt door.

## Changelog
- `ArticleToGroupDialog`: with a fixed group, an extra `ArticlePicker` (kind `group`, excluding the group itself) emits `mergeGroup`.
- `ArticleSubItems` opens the existing `ArticleGroupsMergeDialog` (TAK-0194, `POST /api/articles/merge-groups`) with this group and the chosen one; new prop `preferredKeepId` makes the open group the default that stays. If the user keeps the other group, the app opens that group's page.
- No backend change.
