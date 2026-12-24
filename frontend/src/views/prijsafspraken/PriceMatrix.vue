<script setup lang="ts">
import { computed, ref } from 'vue'

import { formatAdjustment, inheritedAdjustment, parseAdjustment, type PriceGroup } from '@/api/price-agreements'

/**
 * The matrix of Beheer > Prijsafspraken: categories as rows (main categories, expandable to level 2 and 3), price groups
 * as columns. A cell holds the typed value; an empty cell shows the inherited value greyed. Discounts and surcharges
 * look different.
 */

export interface MatrixCategory {
  id: string
  parent_id: string | null
  level: number
  name: string
}

const props = defineProps<{
  categories: readonly MatrixCategory[]
  groups: readonly PriceGroup[]
}>()

/** Typed text per cell, keyed `<group>|<category>`. */
const cells = defineModel<Record<string, string>>({ required: true })

defineEmits<{ rename: [group: PriceGroup]; remove: [group: PriceGroup] }>()

const open = ref<Set<string>>(new Set())
const parents = computed(() => new Map(props.categories.map((category) => [category.id, category.parent_id])))
const children = computed(() => {
  const map = new Map<string | null, MatrixCategory[]>()
  for (const category of props.categories) map.set(category.parent_id, [...(map.get(category.parent_id) ?? []), category])
  return map
})

/** The visible rows: every main category, and the children of the open ones. */
const rows = computed(() => {
  const list: MatrixCategory[] = []
  const walk = (parentId: string | null): void => {
    for (const category of children.value.get(parentId) ?? []) {
      list.push(category)
      if (open.value.has(category.id)) walk(category.id)
    }
  }
  walk(null)
  return list
})

function toggle(id: string): void {
  const next = new Set(open.value)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  open.value = next
}

function key(groupId: string, categoryId: string): string {
  return `${groupId}|${categoryId}`
}

/** Own values of one group, from what is typed now (only valid ones). */
function ownOf(groupId: string): Map<string, number> {
  const own = new Map<string, number>()
  for (const category of props.categories) {
    const value = parseAdjustment(cells.value[key(groupId, category.id)] ?? '')
    if (typeof value === 'number') own.set(category.id, value)
  }
  return own
}

const owns = computed(() => new Map(props.groups.map((group) => [group.id, ownOf(group.id)])))

function placeholder(groupId: string, categoryId: string): string {
  const inherited = inheritedAdjustment(categoryId, parents.value, owns.value.get(groupId) ?? new Map<string, number>())
  return inherited === null ? '' : formatAdjustment(inherited)
}

/** discount, surcharge or invalid, for the colour of the cell. */
function tone(groupId: string, categoryId: string): string {
  const text = cells.value[key(groupId, categoryId)] ?? ''
  const value = parseAdjustment(text)
  if (value === null) return 'matrix__cell--invalid'
  if (value === undefined) return ''
  return value < 0 ? 'matrix__cell--discount' : value > 0 ? 'matrix__cell--surcharge' : ''
}

function update(groupId: string, categoryId: string, text: string): void {
  cells.value = { ...cells.value, [key(groupId, categoryId)]: text }
}
</script>

<template>
  <div
    class="matrix"
    data-layout-scroll-x
    tabindex="0"
    role="region"
    aria-label="Prijsafspraken per categorie"
  >
    <table class="matrix__table">
      <caption class="matrix__caption">
        Aanpassing in % op de brutoprijs per prijsgroep en categorie
      </caption>
      <thead>
        <tr>
          <th scope="col">
            Categorie
          </th>
          <th
            v-for="group in groups"
            :key="group.id"
            scope="col"
            class="matrix__group"
          >
            <span>{{ group.name }}</span>
            <span class="matrix__group-actions">
              <button
                type="button"
                class="matrix__link"
                @click="$emit('rename', group)"
              >Hernoemen</button>
              <button
                type="button"
                class="matrix__link matrix__link--danger"
                @click="$emit('remove', group)"
              >Verwijderen</button>
            </span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="category in rows"
          :key="category.id"
        >
          <th
            scope="row"
            :class="`matrix__category matrix__category--level${String(category.level)}`"
          >
            <button
              v-if="children.has(category.id)"
              type="button"
              class="matrix__toggle"
              :aria-expanded="open.has(category.id)"
              @click="toggle(category.id)"
            >
              {{ open.has(category.id) ? '▾' : '▸' }} {{ category.name }}
            </button>
            <span v-else>{{ category.name }}</span>
          </th>
          <td
            v-for="group in groups"
            :key="group.id"
          >
            <input
              :value="cells[key(group.id, category.id)] ?? ''"
              :placeholder="placeholder(group.id, category.id)"
              :aria-label="`${group.name}, ${category.name}`"
              :aria-invalid="tone(group.id, category.id) === 'matrix__cell--invalid' ? 'true' : undefined"
              inputmode="text"
              :class="['matrix__cell', tone(group.id, category.id)]"
              @input="update(group.id, category.id, ($event.target as HTMLInputElement).value)"
            >
          </td>
        </tr>
      </tbody>
      <tfoot>
        <tr>
          <th scope="row">
            Aantal klanten
          </th>
          <td
            v-for="group in groups"
            :key="group.id"
            class="matrix__count"
          >
            {{ group.customer_count }}
          </td>
        </tr>
      </tfoot>
    </table>
  </div>
</template>

<style scoped>
.matrix {
  overflow-x: auto;
  max-width: 100%;
}

.matrix__table {
  width: 100%;
  border-collapse: collapse;
}

.matrix__caption {
  text-align: left;
  color: var(--color-text-muted);
  padding-bottom: 8px;
}

.matrix__table th,
.matrix__table td {
  padding: 6px 8px;
  border-bottom: 1px solid var(--color-line-soft);
  text-align: left;
  vertical-align: middle;
}

.matrix__group {
  min-width: 7rem;
}

.matrix__group-actions {
  display: flex;
  gap: 8px;
  font-weight: normal;
  font-size: 0.8125rem;
}

.matrix__link,
.matrix__toggle {
  border: 0;
  background: none;
  padding: 0;
  color: inherit;
  font: inherit;
  cursor: pointer;
  text-decoration: underline;
}

.matrix__link {
  min-height: 24px;
  min-width: 24px;
}

.matrix__link--danger {
  color: var(--color-danger);
}

.matrix__toggle {
  text-decoration: none;
  font-weight: 600;
  min-height: 44px;
}

.matrix__category--level2 {
  padding-left: 24px;
}

.matrix__category--level3 {
  padding-left: 40px;
}

.matrix__cell {
  width: 5.5rem;
  min-height: 44px;
  padding: 4px 8px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
}

.matrix__cell::placeholder {
  color: var(--color-text-muted);
}

.matrix__cell--discount {
  background: var(--color-ok-soft);
}

.matrix__cell--surcharge {
  background: var(--color-warn-soft);
  border-color: var(--color-warning);
}

.matrix__cell--invalid {
  border-color: var(--color-danger);
  background: var(--color-danger-soft);
}

.matrix__count {
  color: var(--color-text-muted);
}
</style>
