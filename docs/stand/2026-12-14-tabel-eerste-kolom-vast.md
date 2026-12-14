# Sticky first table column (2026-12-14)

- Done: `frontend/src/components/ui/UiTable.vue` keeps the first column in view below 700 px while the table scrolls
  sideways (second column when the first holds a selection checkbox), matching `.tablewrap` in the old app's
  `shared/brand.css`. Covers every screen that uses `UiTable`.
- Follows: the few screens with their own table markup (`kd-table` in klantdossiers, `pt-table`) do not have it yet.
