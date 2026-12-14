---
titel: Sorteren op elke kolom in tabellen
---

## Nieuws
- Elke tabel sorteert nu op elke kolom: klik op de kolomkop voor oplopend en aflopend.

## Changelog
UiTable: every labelled column sorts by default (`sortable: false` opts out; unlabeled columns and `head-<key>` slots never sort). Without `v-model:sort` the table sorts the given rows itself (nl locale, numeric text, nl dates, money/percentages, empty last); with `v-model:sort` the screen still sorts and only `sortable: true` columns get a button. Melding: TAK-0047.
