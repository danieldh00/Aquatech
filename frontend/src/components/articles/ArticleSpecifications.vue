<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { cellText, fetchArticleSpecs, horsepowerFromKw, isHorsepower, saveArticleSpecs, type CategorySpecRow, type SpecGrid, type SpecGridRow } from '@/api/specifications'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/**
 * Card "Specificaties" of an article (Melding: TAK-0160): the technical attributes of its category. A loose article is
 * a two-column list; an artikelgroep is a grid with a row per sub-article and on top "Gelijk voor alle varianten" (a
 * value there counts for every sub-article without an own value, shown grey and italic). Tab/Enter move through the
 * grid, a block pasted from Excel fills the cells from the cursor on, an empty required cell is marked and an empty
 * horsepower cell is filled from kW × 1,36.
 */

const props = defineProps<{ articleId: string }>()

const grid = ref<SpecGrid | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
/** Cell text per "articleId.attributeId". */
const texts = ref<Record<string, string>>({})
const original = ref<Record<string, string>>({})
const saving = useSubmit()
const block = useDirtyBlock('Specificaties', () => texts.value)

const attributes = computed(() => grid.value?.attributes ?? [])
const groupRow = computed(() => grid.value?.group ?? null)
/** The rows of the grid: the group row first ("Gelijk voor alle varianten"), then the sub-articles. */
const gridRows = computed<SpecGridRow[]>(() => (grid.value === null ? [] : [...(groupRow.value === null ? [] : [groupRow.value]), ...grid.value.rows]))
const isGroupGrid = computed(() => groupRow.value !== null)
const dirty = computed(() => Object.keys(texts.value).some((key) => (texts.value[key] ?? '') !== (original.value[key] ?? '')))
const kwAttribute = computed(() => attributes.value.find((attribute) => attribute.type === 'getal' && attribute.unit.trim().toLowerCase() === 'kw'))

watch(() => props.articleId, load, { immediate: true })

async function load(): Promise<void> {
  loadError.value = null
  try {
    fill(await fetchArticleSpecs(props.articleId))
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

/** Puts the server's grid in the cells. */
function fill(data: SpecGrid): void {
  grid.value = data
  const next: Record<string, string> = {}
  for (const row of [...(data.group === null ? [] : [data.group]), ...data.rows]) {
    for (const attribute of data.attributes) next[key(row.id, attribute.id)] = cellText(attribute, row.values[attribute.id])
  }
  texts.value = next
  original.value = { ...next }
  block.markClean()
}

function key(articleId: string, attributeId: string): string {
  return `${articleId}.${attributeId}`
}

function heading(attribute: CategorySpecRow): string {
  return attribute.unit === '' ? attribute.name : `${attribute.name} (${attribute.unit})`
}

/** The group value a sub-article cell inherits while it is empty. */
function inherited(row: SpecGridRow, attribute: CategorySpecRow): string {
  if (groupRow.value === null || row.id === groupRow.value.id) return ''
  return texts.value[key(groupRow.value.id, attribute.id)] ?? ''
}

/** A required cell that is empty and inherits nothing. */
function missing(row: SpecGridRow, attribute: CategorySpecRow): boolean {
  if (!attribute.required || (groupRow.value !== null && row.id === groupRow.value.id)) return false
  return (texts.value[key(row.id, attribute.id)] ?? '').trim() === '' && inherited(row, attribute).trim() === ''
}

function choicesId(attribute: CategorySpecRow): string | undefined {
  if (attribute.type === 'keuzelijst' || attribute.type === 'janee') return `spec-choices-${attribute.id}`
  return undefined
}

function choicesOf(attribute: CategorySpecRow): string[] {
  return attribute.type === 'janee' ? ['Ja', 'Nee'] : attribute.choices
}

/** After a kW cell: an empty pk cell of the same row gets kW × 1,36. */
function afterChange(row: SpecGridRow, attribute: CategorySpecRow): void {
  if (kwAttribute.value?.id !== attribute.id) return
  for (const target of attributes.value.filter(isHorsepower)) {
    const targetKey = key(row.id, target.id)
    if ((texts.value[targetKey] ?? '').trim() !== '') continue
    const horsepower = horsepowerFromKw(texts.value[key(row.id, attribute.id)] ?? '')
    if (horsepower !== '') texts.value[targetKey] = horsepower
  }
}

/** Enter moves one row down (Shift+Enter up), like a spreadsheet. */
function onEnter(event: KeyboardEvent, rowIndex: number, columnIndex: number): void {
  event.preventDefault()
  focusCell(rowIndex + (event.shiftKey ? -1 : 1), columnIndex)
}

function focusCell(rowIndex: number, columnIndex: number): void {
  const row = gridRows.value[rowIndex]
  const attribute = attributes.value[columnIndex]
  if (row === undefined || attribute === undefined) return
  document.getElementById(`spec-${row.id}-${attribute.id}`)?.focus()
}

/** A block from Excel (tabs and lines) fills the cells from this one on; one plain value is pasted as usual. */
function onPaste(event: ClipboardEvent, rowIndex: number, columnIndex: number): void {
  const text = event.clipboardData?.getData('text/plain') ?? ''
  if (!text.includes('\t') && !text.trim().includes('\n')) return
  event.preventDefault()
  const lines = text.replace(/\r/g, '').replace(/\n$/, '').split('\n')
  lines.forEach((line, lineOffset) => {
    const row = gridRows.value[rowIndex + lineOffset]
    if (row === undefined) return
    line.split('\t').forEach((value, cellOffset) => {
      const attribute = attributes.value[columnIndex + cellOffset]
      if (attribute === undefined) return
      texts.value[key(row.id, attribute.id)] = value.trim()
      afterChange(row, attribute)
    })
  })
}

async function save(): Promise<void> {
  notice.value = null
  const cells: Record<string, Record<string, string>> = {}
  for (const [cellKey, text] of Object.entries(texts.value)) {
    if (text === (original.value[cellKey] ?? '')) continue
    const [articleId = '', attributeId = ''] = cellKey.split('.')
    cells[articleId] = { ...cells[articleId], [attributeId]: text }
  }
  if (Object.keys(cells).length === 0) return
  const ok = await saving.run(async () => {
    fill(await saveArticleSpecs(props.articleId, cells))
  })
  if (ok) notice.value = 'De specificaties zijn opgeslagen.'
}

function cellError(row: SpecGridRow, attribute: CategorySpecRow): string | undefined {
  return saving.fieldError(`cells.${row.id}.${attribute.id}`)
}
</script>

<template>
  <UiCard title="Specificaties">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De specificaties konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <template v-else-if="grid !== null">
      <UiEmpty v-if="grid.category_id === null">
        Kies eerst een categorie: de kenmerken komen uit de categorie.
      </UiEmpty>
      <UiEmpty v-else-if="attributes.length === 0">
        Deze categorie heeft nog geen kenmerken. Stel ze in bij Beheer › Specificaties.
      </UiEmpty>
      <form
        v-else
        novalidate
        @submit.prevent="save"
      >
        <UiAlert
          v-if="notice"
          tone="success"
        >
          {{ notice }}
        </UiAlert>
        <UiAlert
          v-if="saving.error.value"
          tone="error"
        >
          {{ saving.error.value }}
        </UiAlert>
        <datalist
          v-for="attribute in attributes.filter((candidate) => choicesId(candidate) !== undefined)"
          :id="choicesId(attribute)"
          :key="attribute.id"
        >
          <option
            v-for="choice in choicesOf(attribute)"
            :key="choice"
            :value="choice"
          />
        </datalist>

        <div
          v-if="isGroupGrid"
          class="spec-grid"
          data-layout-scroll-x
        >
          <table class="spec-grid__table">
            <thead>
              <tr>
                <th scope="col">
                  Variant
                </th>
                <th
                  v-for="attribute in attributes"
                  :key="attribute.id"
                  scope="col"
                >
                  {{ heading(attribute) }}<span
                    v-if="attribute.required"
                    class="spec-grid__required"
                    title="Verplicht"
                  > *</span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(row, rowIndex) in gridRows"
                :key="row.id"
                :class="{ 'spec-grid__group': rowIndex === 0 }"
              >
                <th scope="row">
                  <template v-if="rowIndex === 0">
                    Gelijk voor alle varianten
                  </template>
                  <template v-else>
                    {{ row.label || row.name }}<span class="muted"> {{ row.code }}</span>
                  </template>
                </th>
                <td
                  v-for="(attribute, columnIndex) in attributes"
                  :key="attribute.id"
                >
                  <input
                    :id="`spec-${row.id}-${attribute.id}`"
                    v-model="texts[key(row.id, attribute.id)]"
                    class="spec-grid__input"
                    :class="{ 'spec-grid__input--missing': missing(row, attribute), 'spec-grid__input--error': cellError(row, attribute) !== undefined }"
                    :list="choicesId(attribute)"
                    :placeholder="inherited(row, attribute)"
                    :title="cellError(row, attribute)"
                    :aria-label="`${heading(attribute)} ${rowIndex === 0 ? 'alle varianten' : row.code}`"
                    :aria-invalid="cellError(row, attribute) !== undefined"
                    autocomplete="off"
                    @change="afterChange(row, attribute)"
                    @keydown.enter="onEnter($event, rowIndex, columnIndex)"
                    @paste="onPaste($event, rowIndex, columnIndex)"
                  >
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <dl
          v-else
          class="spec-list"
        >
          <template
            v-for="(attribute, columnIndex) in attributes"
            :key="attribute.id"
          >
            <dt>
              <label :for="`spec-${gridRows[0]?.id}-${attribute.id}`">{{ heading(attribute) }}<span
                v-if="attribute.required"
                class="spec-grid__required"
              > *</span></label>
            </dt>
            <dd>
              <input
                v-if="gridRows[0] !== undefined"
                :id="`spec-${gridRows[0].id}-${attribute.id}`"
                v-model="texts[key(gridRows[0].id, attribute.id)]"
                class="spec-grid__input"
                :class="{ 'spec-grid__input--missing': missing(gridRows[0], attribute), 'spec-grid__input--error': cellError(gridRows[0], attribute) !== undefined }"
                :list="choicesId(attribute)"
                :aria-invalid="cellError(gridRows[0], attribute) !== undefined"
                autocomplete="off"
                @change="afterChange(gridRows[0], attribute)"
                @keydown.enter.prevent="focusCell(0, columnIndex + 1)"
                @paste="onPaste($event, 0, columnIndex)"
              >
              <small
                v-if="gridRows[0] !== undefined && cellError(gridRows[0], attribute)"
                class="spec-grid__message"
              >{{ cellError(gridRows[0], attribute) }}</small>
            </dd>
          </template>
        </dl>

        <p class="muted spec-grid__hint">
          Meerdere keuzes scheiden met ;. Een blok uit Excel plakken vult de cellen vanaf de cursor.
        </p>
        <div class="card-actions">
          <UiButton
            type="submit"
            variant="primary"
            :disabled="!dirty"
            :busy="saving.busy.value"
          >
            Opslaan
          </UiButton>
        </div>
      </form>
    </template>
  </UiCard>
</template>

<style scoped>
.spec-grid {
  overflow-x: auto;
}

.spec-grid__table {
  border-collapse: collapse;
  min-width: 100%;
}

.spec-grid__table th,
.spec-grid__table td {
  padding: 4px 6px;
  border-bottom: 1px solid var(--color-border);
  text-align: left;
  vertical-align: middle;
  white-space: nowrap;
}

.spec-grid__group th,
.spec-grid__group td {
  background: var(--color-th);
}

.spec-grid__input {
  width: 100%;
  min-width: 90px;
  min-height: 32px;
  padding: 4px 6px;
  border: 1px solid var(--color-border);
  border-radius: 4px;
  font: inherit;
}

.spec-grid__input::placeholder {
  color: var(--color-text-muted);
  font-style: italic;
}

.spec-grid__input--missing {
  border-color: var(--color-warning);
  background: var(--color-warn-soft);
}

.spec-grid__input--error {
  border-color: var(--color-danger);
}

.spec-grid__required {
  color: var(--color-danger);
}

.spec-grid__message {
  color: var(--color-danger);
}

.spec-grid__hint {
  margin: 8px 0 0;
}

.spec-list {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
  gap: 6px 12px;
  align-items: center;
  margin: 0;
}

.spec-list dd {
  display: grid;
  gap: 2px;
  margin: 0;
}

@media (max-width: 640px) {
  .spec-list {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
