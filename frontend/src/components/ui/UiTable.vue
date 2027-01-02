<script setup lang="ts" generic="Row">
import { computed, getCurrentInstance, inject, useSlots } from 'vue'
import { routerKey, type RouteLocationRaw } from 'vue-router'

import { can } from '@/session'

import UiEmpty from './UiEmpty.vue'
import { sortKeyOf, sortRows, type SortState } from './sort'

/**
 * Typed table. Cells print `row[key]` when it is a string or number; a `cell-<key>` slot overrides that.
 * Width is a preset (no inline styles allowed by the CSP). The wrapper scrolls sideways, the page never does.
 * Every column sorts by default (click the header: ascending, descending; aria-sort on the th). Opt out with
 * `sortable: false`; a column filled by a `cell-<key>` slot sorts on `row[sortKey ?? key]` or on its `sortValue(row)`, and gets
 * no button when neither gives a value. Columns without a label (checkbox/action columns) and columns with a `head-<key>` slot never sort.
 * Without `v-model:sort` the table sorts the rows it is given (the loaded page for a server-paginated list).
 * With `v-model:sort` the screen sorts (on the server or in the list): the table only reports the choice and
 * only columns marked `sortable: true` get a header button. With `v-model:row-sort` the table keeps sorting itself and
 * the screen only knows the choice.
 */
interface Column<Row> {
  key: string
  label: string
  align?: 'left' | 'right'
  width?: 'small' | 'medium' | 'large'
  sortable?: boolean
  /** Row field to sort on when it is not `row[key]` (slot-filled columns). */
  sortKey?: string
  /** Value to sort on when no single row field fits (slot-filled columns). */
  sortValue?: (row: Row) => unknown
  /** Only shown to a user whose role has this right, such as `gegevens.marges`; the server leaves the field out too. */
  right?: string
}

const screenSort = defineModel<SortState | undefined>('sort', { default: undefined })
/** The sort the table does itself, for a screen that keeps it (in the address). */
const rowSort = defineModel<SortState | undefined>('rowSort', { default: undefined })

const props = defineProps<{
  columns: readonly Column<Row>[]
  rows: readonly Row[]
  rowKey: (row: Row) => string
  caption?: string
  empty?: string
  /** Extra class on a body row (for example an indented sub-row). */
  rowClass?: (row: Row) => string | undefined
  /** Where a click on the row goes (the whole row is clickable; keep a link in one cell for keyboard users). */
  rowTo?: (row: Row) => RouteLocationRaw
  /** Extra attributes and listeners on a body row, by its place in the shown rows (for example drag-and-drop reordering). */
  rowAttrs?: (row: Row, index: number) => Record<string, unknown>
}>()

/** The router when the app has one; tables in a test without router just do not navigate. */
const router = inject(routerKey, null)

/** Open the row's target, unless the click was on a link, button or field (those do their own thing) or the user is selecting text. */
function openRow(row: Row, event: MouseEvent): void {
  if (!props.rowTo || !router || event.defaultPrevented || event.button !== 0) return
  const target = event.target as HTMLElement | null
  if (target?.closest('a, button, input, select, textarea, label')) return
  if (window.getSelection()?.toString()) return
  if (event.ctrlKey || event.metaKey) {
    window.open(router.resolve(props.rowTo(row)).href, '_blank')
    return
  }
  void router.push(props.rowTo(row))
}

defineSlots<Record<`cell-${string}`, (props: { row: Row }) => unknown> & Record<`head-${string}`, () => unknown>>()

const slots = useSlots()
/** True when the parent binds `v-model:sort` or `@update:sort`: then the parent sorts. */
const controlled = ((getCurrentInstance()?.vnode.props ?? {}) as Record<string, unknown>)['onUpdate:sort'] !== undefined
const sort = controlled ? screenSort : rowSort

const shownColumns = computed(() => props.columns.filter((column) => column.right === undefined || can(column.right)))

/** Whether a column has a sort button. */
function isSortable(column: Column<Row>): boolean {
  if (slots[`head-${column.key}`]) return false
  if (controlled) return column.sortable === true
  if (column.sortable === false || column.label.trim() === '') return false
  if (column.sortValue || props.rows.length === 0) return true
  const field = column.sortKey ?? column.key
  return props.rows.some((row) => sortKeyOf((row as Record<string, unknown>)[field]) !== undefined)
}

const shownRows = computed<readonly Row[]>(() => {
  const choice = sort.value
  const column = shownColumns.value.find((candidate) => candidate.key === choice?.key)
  if (controlled || !choice || !column || !isSortable(column)) return props.rows
  const field = column.sortKey
  return sortRows(props.rows, choice, column.sortValue ?? (field ? (row: Row) => (row as Record<string, unknown>)[field] : undefined))
})

/** Next sort after a click on a header: a new column starts ascending, the same column flips. */
function toggleSort(key: string): void {
  sort.value = sort.value?.key === key && sort.value.direction === 'asc' ? { key, direction: 'desc' } : { key, direction: 'asc' }
}

/** The aria-sort value of a header. */
function ariaSort(key: string): 'ascending' | 'descending' | 'none' {
  if (sort.value?.key !== key) return 'none'
  return sort.value.direction === 'asc' ? 'ascending' : 'descending'
}

/** Text for the fallback cell: only strings and numbers are printed. */
function cellText(row: Row, key: string): string {
  const value = (row as Record<string, unknown>)[key]
  return typeof value === 'string' || typeof value === 'number' ? String(value) : ''
}
</script>

<template>
  <div
    class="ui-table-wrap"
    data-layout-scroll-x
    tabindex="0"
    role="region"
    :aria-label="caption"
  >
    <table class="ui-table">
      <!-- Visually hidden on purpose (1px box), so the layout check skips it. -->
      <caption
        v-if="caption"
        class="ui-table__caption"
        data-layout-ignore
      >
        {{ caption }}
      </caption>
      <thead>
        <tr>
          <th
            v-for="column in shownColumns"
            :key="column.key"
            scope="col"
            :class="[`ui-table--${column.align ?? 'left'}`, column.width && `ui-table--w-${column.width}`]"
            :aria-sort="isSortable(column) ? ariaSort(column.key) : undefined"
          >
            <slot :name="`head-${column.key}`">
              <button
                v-if="isSortable(column)"
                type="button"
                class="ui-table__sort"
                @click="toggleSort(column.key)"
              >
                {{ column.label }}<span
                  :class="['ui-table__arrow', sort?.key !== column.key && 'ui-table__arrow--idle']"
                  aria-hidden="true"
                >{{ sort?.key === column.key ? (sort.direction === 'asc' ? ' ▲' : ' ▼') : ' ↕' }}</span>
              </button>
              <template v-else>
                {{ column.label }}
              </template>
            </slot>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(row, index) in shownRows"
          :key="rowKey(row)"
          v-bind="rowAttrs?.(row, index)"
          :class="[rowClass?.(row), rowTo && 'ui-table__row--link']"
          @click="openRow(row, $event)"
        >
          <td
            v-for="column in shownColumns"
            :key="column.key"
            :data-label="column.label"
            :class="[`ui-table--${column.align ?? 'left'}`, column.width && `ui-table--w-${column.width}`]"
          >
            <slot
              :name="`cell-${column.key}`"
              :row="row"
            >
              {{ cellText(row, column.key) }}
            </slot>
          </td>
        </tr>
      </tbody>
    </table>
    <UiEmpty v-if="rows.length === 0">
      {{ empty ?? 'Geen gegevens.' }}
    </UiEmpty>
  </div>
</template>

<style scoped>
.ui-table-wrap {
  overflow-x: auto;
  max-width: 100%;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.ui-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}

.ui-table th,
.ui-table td {
  padding: 9px 12px;
  border-bottom: 1px solid var(--color-border);
  vertical-align: middle;
  white-space: nowrap;
}

.ui-table__row--link {
  cursor: pointer;
}

.ui-table tbody tr:last-child td {
  border-bottom: 0;
}

/* Like table.grid of the old app: row tint on hover, plain links, monospace codes and a small second line. */
.ui-table tbody tr:hover > td {
  background: var(--at-green-soft);
}

.ui-table :deep(a) {
  color: var(--color-accent);
  text-decoration: none;
}

.ui-table :deep(a:hover) {
  text-decoration: underline;
}

.ui-table :deep(.code) {
  font-family: ui-monospace, monospace;
  font-size: 12px;
  font-weight: 700;
  color: var(--color-text);
}

/* Buttons next to each other in a cell keep room between them. */
.ui-table td > :deep(.ui-button + .ui-button) {
  margin-left: 8px;
}

.ui-table :deep(.sub) {
  display: block;
  font-size: 12px;
  color: var(--color-text-muted);
  white-space: normal;
}

.ui-table input[type='checkbox'] {
  margin: 0;
  accent-color: var(--color-accent);
}

.ui-table th {
  background: var(--color-th);
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.ui-table__sort {
  min-height: 24px;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  letter-spacing: inherit;
  text-transform: inherit;
  cursor: pointer;
}

.ui-table__arrow--idle {
  font-size: 10px;
  opacity: 0.35;
}

.ui-table__sort:hover {
  color: var(--color-text);
}

.ui-table--left {
  text-align: left;
}

.ui-table--right {
  text-align: right;
}

.ui-table--w-small {
  width: 6rem;
}

.ui-table--w-medium {
  width: 12rem;
}

.ui-table--w-large {
  width: 24rem;
  white-space: normal;
}

/*
 * Narrow screens: the first column stays in view while the table scrolls sideways, like the old app (brand.css,
 * .tablewrap). With a selection checkbox in the first column, the second column sticks instead.
 */
@media (max-width: 700px) {
  .ui-table {
    border-collapse: separate;
    border-spacing: 0;
  }

  .ui-table:not(:has(> tbody > tr > td:first-child input[type='checkbox'])) > :is(thead, tbody) > tr > :is(th, td):first-child,
  .ui-table:has(> tbody > tr > td:first-child input[type='checkbox']) > :is(thead, tbody) > tr > :is(th, td):nth-child(2) {
    position: sticky;
    left: 0;
    z-index: 1;
    max-width: min(46vw, 190px);
    overflow: hidden;
    text-overflow: ellipsis;
    background-color: var(--color-surface);
    box-shadow: 6px 0 6px -6px var(--color-shadow);
  }

  .ui-table:not(:has(> tbody > tr > td:first-child input[type='checkbox'])) > thead > tr > th:first-child,
  .ui-table:has(> tbody > tr > td:first-child input[type='checkbox']) > thead > tr > th:nth-child(2) {
    z-index: 2;
    background-color: var(--color-th);
  }
}

.ui-table__caption {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
</style>
