# Frontend (hub/frontend)

Only the rules for the frontend; on conflict the root `CLAUDE.md` wins. The full memory is in the root `CLAUDE.md` (search by term).

- Plain `<script>` tags (no ES modules), all URLs relative, no CDNs (vendor locally in `<module>/vendor/`). Scripts/CSS with `?v=<version>`.
- A module = folder with its own `index.html`; a new module page loads `dashboard/modules.js` and then `shared/sidebar.js`. Register the module in `dashboard/modules.js` (with `right`, optionally `configuration`).
- `api/me` and `api/config` only via `getJson` from `shared/common.js` (one request per page); independent requests in parallel; back button via `origin()`, refresh after return with `onReturn()`. Links to an item direct (`?id=`), never via an overview.
- Colors via `--at-*` variables, never hardcoded. Layout with the classes from `shared/layout.css`; neatly aligned at 1440 and 375 px (check via DOM/CSS, no screenshots).
- A fallback message for a status without `message` via `AquatechCommon.statusMessage(status)`, never `HTTP ${status}`.
- A new address field: `data-address-lookup` + `shared/address-lookup.js`. A new print document: `AquatechDocLayout`. Load Excel via `excel()` (no exceljs script tag).
- Rights only hide; the server enforces them.
- Long lists: a `table.grid` gets pagination by itself (load `shared/pager.js` + `pager.css`); "select all" via `AquatechPager.shownIds(table)`; `data-no-pager` only for a list that draws in portions itself (`AquatechPager.attach`).
