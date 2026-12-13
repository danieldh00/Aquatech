<script setup lang="ts" generic="Row">
import UiEmpty from './UiEmpty.vue'

/**
 * Typed table. Cells print `row[key]` when it is a string or number; a `cell-<key>` slot overrides that.
 * Width is a preset (no inline styles allowed by the CSP). The wrapper scrolls sideways, the page never does.
 */
interface Column {
  key: string
  label: string
  align?: 'left' | 'right'
  width?: 'small' | 'medium' | 'large'
}

defineProps<{
  columns: readonly Column[]
  rows: readonly Row[]
  rowKey: (row: Row) => string
  caption?: string
  empty?: string
}>()

defineSlots<Record<`cell-${string}`, (props: { row: Row }) => unknown> & Record<`head-${string}`, () => unknown>>()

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
            v-for="column in columns"
            :key="column.key"
            scope="col"
            :class="[`ui-table--${column.align ?? 'left'}`, column.width && `ui-table--w-${column.width}`]"
          >
            <slot :name="`head-${column.key}`">
              {{ column.label }}
            </slot>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="row in rows"
          :key="rowKey(row)"
        >
          <td
            v-for="column in columns"
            :key="column.key"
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
  padding: 8px 10px;
  border-bottom: 1px solid var(--color-border);
  vertical-align: top;
  white-space: nowrap;
}

.ui-table th {
  background: var(--color-th);
  color: var(--color-text-muted);
  font-size: 12px;
  letter-spacing: 0.04em;
  text-transform: uppercase;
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

.ui-table__caption {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
</style>
