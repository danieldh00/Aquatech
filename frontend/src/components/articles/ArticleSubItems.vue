<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { checkSubItemRows, detachSubItem, fetchArticle, renameArticle, reorderSubItems, setSubValue, type Article, type ArticleSummary } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import type { MissingVariant, SeriesVariants, SpecGridRow } from '@/api/specifications'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiRowMenu from '@/components/ui/UiRowMenu.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useDragOrder } from '@/composables/useDragOrder'
import { formatCents } from '@/utils/money'

import ArticleGroupsMergeDialog from './ArticleGroupsMergeDialog.vue'
import ArticleSeriesVariantDialog from './ArticleSeriesVariantDialog.vue'
import ArticleSubItemCopy from './ArticleSubItemCopy.vue'
import ArticleSubItemMessage from './ArticleSubItemMessage.vue'
import ArticleSubItemsMoveDialog from './ArticleSubItemsMoveDialog.vue'
import ArticleToGroupDialog from './ArticleToGroupDialog.vue'
import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from './optionValue'
import { useSeriesVariants } from './useSeriesVariants'
import { TOO_MANY, useSubItemSheet, type AddedRow } from './useSubItemSheet'

/**
 * Card "Subartikelen" of an article group (TAK-0081): the list in display order (drag the handle, saved at once; Omhoog and
 * Omlaag in the ⋯ menu for the keyboard), checkboxes to move several rows at once (TAK-0647), the Naam and the option value of each row editable in place (TAK-0325, TAK-0157),
 * per row Kopiëren, Losmaken and Verplaatsen in the ⋯ menu (TAK-0323), "+ Bestaand artikel toevoegen" (loose articles, or another main
 * product whose sub-articles are merged in) and "+ Nieuw subartikel" (opens the new-article screen with this group as
 * Hoofdproduct, TAK-0137). The column Fabrikantcode takes a pasted column from Excel; that and the new rows it makes are
 * saved with Opslaan (TAK-0643). Variants that a PDF has and this list does not stand below them (TAK-0639);
 * "Toevoegen" first asks to check the name and option value.
 */

const props = defineProps<{ group: Article }>()
/** What the PDFs say about the variants; null until they are read, now or before, here or by "Specificaties". */
const variants = defineModel<SeriesVariants | null>('variants', { default: null })
const emit = defineEmits<{
  saved: [article: Article]
  /** A variant from the PDF was made; its row in the grid of "Specificaties". */
  added: [row: SpecGridRow]
  /** These sub-articles got a manufacturer number and there is a PDF to read their specifications from. */
  numbered: [articleIds: string[]]
}>()

type SubRow = Article['sub_items'][number]
const rows = ref<SubRow[]>([...props.group.sub_items])
const listError = ref<string | null>(null)
const addOpen = ref(false)
const copying = ref<SubRow | null>(null)
const copyOpen = computed({
  get: () => copying.value !== null,
  set: (value: boolean) => {
    if (!value) copying.value = null
  },
})
/** The rows that the dialog "Verplaatsen" is open for: the ticked ones, or the one whose menu was used. */
const moving = ref<SubRow[]>([])
const moveOpen = ref(false)
const ticked = ref<string[]>([])
/** In list order, and only what is still in the list. */
const tickedRows = computed(() => rows.value.filter((row) => ticked.value.includes(row.id)))

function startMove(chosen: SubRow[]): void {
  moving.value = chosen
  moveOpen.value = true
}

async function moved(): Promise<void> {
  ticked.value = []
  await linked()
}

watch(() => props.group.sub_items, (items) => {
  rows.value = [...items]
})

const sheet = useSubItemSheet(() => props.group, rows, (article) => {
  const before = new Map(props.group.sub_items.map((row) => [row.id, row.manufacturer_code]))
  const numbered = article.sub_items.filter((row) => row.manufacturer_code !== '' && before.get(row.id) !== row.manufacturer_code).map((row) => row.id)
  emit('saved', article)
  void afterNumbers(article.id, numbered)
})
const series = useSeriesVariants(() => props.group.id, variants, {
  async exists(name, number) {
    const [answer] = await checkSubItemRows(props.group.id, [{ id: null, number, value: name, code: 'NIEUW' }])
    if (!answer?.article) return false
    sheet.addRow(number, name)
    return true
  },
  added(row, number) {
    emit('added', row)
    // Its number from the PDF is a proposal too: it waits for Opslaan.
    if (number !== '') sheet.propose(row.id, number)
  },
})

/** Codes were pasted in the field for new codes: a PDF that is read for those fills nothing in at the existing rows. */
let onlyNewRows = false

/** A PDF that was read just now: its numbers go in the empty fields as a proposal. */
watch(() => variants.value?.read_at, (readAt) => {
  if (readAt !== undefined && !onlyNewRows) sheet.proposeAll(variants.value?.numbers ?? [])
}, { immediate: true })
const noNumbers = computed(() => variants.value?.read_at !== undefined && variants.value.pdf && variants.value.numbers.length === 0)

/** After saving, "Specificaties" gets a proposal from the PDF, once it is known that there is one. */
async function afterNumbers(groupId: string, articleIds: string[]): Promise<void> {
  await series.compared()
  if (articleIds.length > 0 && groupId === props.group.id && variants.value?.pdf === true) emit('numbered', articleIds)
}

function paste(row: ListRow, event: ClipboardEvent): void {
  if (!sheet.paste(listRows.value.indexOf(row), event)) return
  onlyNewRows = false
  void series.compare()
}

/** What is typed in the field for new codes, above the list. */
const newNumber = ref('')

/** The new rows stand at the bottom of the list, so the field says where they went and what it left out. */
const newNumberNote = computed(() => {
  const count = sheet.added.value.length
  const notes = ['Elke code wordt een nieuwe rij onderaan de lijst.']
  if (count > 0) notes[0] = count === 1 ? 'Er staat 1 nieuwe rij onderaan de lijst.' : `Er staan ${String(count)} nieuwe rijen onderaan de lijst.`
  if (sheet.skipped.value.length > 0) notes.push(`Staat al in de lijst en is niet toegevoegd: ${sheet.skipped.value.join(', ')}.`)
  return notes.join(' ')
})

/** Said at the field above the list: the other errors stand at Opslaan, which a long list keeps out of sight. */
const tooMany = computed(() => sheet.error.value === TOO_MANY)

function addTyped(): void {
  const number = newNumber.value
  newNumber.value = ''
  if (number.trim() !== '') sheet.addNumbers([number])
}

async function pasteNew(event: ClipboardEvent): Promise<void> {
  newNumber.value = ''
  sheet.pasteNew(event)
  if (sheet.added.value.length === 0) return
  onlyNewRows = true
  await series.compare()
  // The list comes back through the screen around this block.
  await nextTick()
  onlyNewRows = false
}

/** The buttons below the field keep the focus where it is: a row that is added on blur would move them away under the mouse. */
function save(): void {
  addTyped()
  void sheet.save()
}

function cancelSheet(): void {
  newNumber.value = ''
  sheet.cancel()
}

/** The sub-articles, below them the new rows that are not saved yet, and then the variants that only the PDF has. */
type ListRow = SubRow & { added?: AddedRow; missing?: MissingVariant }
/** Without the ones that stand in the list by now, as a new row or as a sub-article that was linked. */
const missingHere = computed(() => {
  const here = new Set([...sheet.added.value.map((row) => row.value), ...rows.value.map((row) => valuesText(row.sub_values))].map((text) => text.trim().toLowerCase()))
  return series.missing.value.filter((variant) => !here.has(variant.name.toLowerCase()))
})
const emptyRow = { code: '', name: '', manufacturer_code: '', sub_values: {}, sale_price_cents: null, archived: false }
const listRows = computed<ListRow[]>(() => [
  ...rows.value,
  ...sheet.added.value.map((added): ListRow => ({ ...emptyRow, id: added.key, added })),
  ...missingHere.value.map((missing): ListRow => ({ ...emptyRow, id: `pdf-${missing.name}`, missing })),
])
function remarkOf(row: ListRow): string {
  if (row.missing !== undefined) return row.missing.doubt !== '' ? `Controleer: ${row.missing.doubt}` : row.missing.source === '' ? '' : `Staat in PDF ${row.missing.source}.`
  const { added } = row
  if (sheet.isProposed(row)) return 'Uit de PDF. Controleer de code.'
  return added === undefined ? series.remark(sheet.numberOf(row), row, `${row.name} ${valuesText(row.sub_values)}`) : series.remark(added.number, null, `${added.name} ${added.value}`.trim())
}
/** The existing article a new row is linked to, so its code and name need no input. */
function linkedArticle(row: ListRow): { code: string; name: string } | null {
  const check = sheet.checks.value[row.id]
  return row.added !== undefined && (check?.action === 'link' || check?.action === 'incomplete') ? check.article : null
}
/** Whether the number of a new row belongs to an article that is there already. */
function exists(row: ListRow): boolean {
  const check = sheet.checks.value[row.id]
  return check?.article != null && check.action !== 'ask'
}
/** A main product with a kind builds the codes of its sub-articles from diameter and thread. */
const hasKind = computed(() => props.group.sub_group_id !== null)

/** Saves the new order; on a failure the list goes back to what the server has. */
const order = useDragOrder(rows, (next) => {
  void saveOrder(next)
})

async function saveOrder(next: SubRow[]): Promise<void> {
  listError.value = null
  try {
    emit('saved', await reorderSubItems(props.group.id, next.map((row) => row.id)))
  } catch (caught) {
    rows.value = [...props.group.sub_items]
    listError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

/** "Losmaken": the sub-article becomes a loose article again, nothing else changes. */
async function detach(row: SubRow): Promise<void> {
  listError.value = null
  try {
    // The answer is the loose article, not the group: the screen would show that article under the address of the group.
    await detachSubItem(row.id)
    emit('saved', await fetchArticle(props.group.id))
  } catch (caught) {
    listError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
}

/** After "+ Bestaand artikel toevoegen" or a merge: the group is read again. */
async function linked(): Promise<void> {
  emit('saved', await fetchArticle(props.group.id))
}

/** The other main product chosen in "+ Bestaand artikel toevoegen" to merge into this group; null when none. */
const mergeWith = ref<ArticleSummary | null>(null)
const mergeOpen = ref(false)
const mergeGroups = computed(() => (mergeWith.value === null ? [] : [{ id: props.group.id, code: props.group.code, name: props.group.name }, mergeWith.value]))

const router = useRouter()

/** After the merge: when the other main product was kept, this group is archived, so its page opens instead. */
async function merged(_message: string, keptId: string): Promise<void> {
  if (keptId === props.group.id) await linked()
  else await router.push({ name: 'article', params: { id: keptId } })
}

function startMerge(other: ArticleSummary): void {
  mergeWith.value = other
  mergeOpen.value = true
}

/** The value of a sub-article as the customer sees it in the dropdown: the values of its options joined. */
function valuesText(values: Record<string, string>): string {
  return Object.values(values).join(' · ')
}

type EditField = 'name' | 'value'

/** The cell being edited (row and column), its draft text and the short feedback after saving (TAK-0157, TAK-0325). */
const editing = ref<{ id: string; field: EditField } | null>(null)
const draft = ref('')
const editError = ref<string | null>(null)
const saved = ref<{ id: string; field: EditField } | null>(null)
let editCancelled = false
let savedTimer: ReturnType<typeof setTimeout> | undefined

const isEditing = (row: SubRow, field: EditField): boolean => editing.value?.id === row.id && editing.value.field === field
const isSaved = (row: SubRow, field: EditField): boolean => saved.value?.id === row.id && saved.value.field === field
const currentText = (row: SubRow, field: EditField): string => (field === 'name' ? row.name : valuesText(row.sub_values))

async function startEdit(row: SubRow, field: EditField): Promise<void> {
  editing.value = { id: row.id, field }
  draft.value = currentText(row, field)
  editError.value = null
  editCancelled = false
  await nextTick()
  document.querySelector<HTMLInputElement>('input[data-edit-input]')?.focus()
}

/** Esc leaves the old text as it was. */
function cancelEdit(): void {
  editCancelled = true
  editing.value = null
  editError.value = null
}

/**
 * Enter or leaving the field saves, exactly as typed apart from the spaces around it; an unchanged text saves nothing. A
 * refused text (empty, double, too long) stays in the field with the message. Returns true when the cell is closed.
 */
async function commitEdit(row: SubRow, field: EditField): Promise<boolean> {
  if (editCancelled || !isEditing(row, field)) return false
  const text = draft.value.trim()
  if (text === currentText(row, field)) {
    editing.value = null
    return true
  }
  editError.value = null
  try {
    emit('saved', await (field === 'name' ? renameArticle(row.id, text) : setSubValue(row.id, text)))
    editing.value = null
    saved.value = { id: row.id, field }
    clearTimeout(savedTimer)
    savedTimer = setTimeout(() => {
      saved.value = null
    }, 2000)
    return true
  } catch (caught) {
    editError.value = caught instanceof ApiValidationError ? Object.values(caught.fieldErrors).flat().join(' ') : caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
    return false
  }
}

/** Tab in the name goes on to the option value of the same row, once the name is saved. */
async function tabToValue(row: SubRow): Promise<void> {
  if (await commitEdit(row, 'name')) await startEdit(rows.value.find((item) => item.id === row.id) ?? row, 'value')
}

onBeforeUnmount(() => {
  clearTimeout(savedTimer)
})

/** The columns of the shared app table; the order is set by dragging, so no column sorts. */
const showMessages = computed(() => sheet.dirty.value || missingHere.value.length > 0)
const columns = computed(() => [
  { key: 'select', label: '', sortable: false },
  { key: 'handle', label: '', sortable: false },
  { key: 'code', label: 'Code', sortable: false },
  { key: 'name', label: 'Naam', width: 'large' as const, sortable: false },
  { key: 'value', label: OPTION_VALUE_LABEL, sortable: false },
  { key: 'number', label: 'Fabrikantcode', sortable: false },
  // While numbers wait for Opslaan the messages take the place of price and status, so they stay in view.
  ...(showMessages.value
    ? [{ key: 'message', label: 'Melding', sortable: false }]
    : [
        { key: 'price', label: 'Verkoopprijs', right: 'gegevens.artikelprijzen', align: 'right' as const, sortable: false },
        { key: 'status', label: 'Status', sortable: false },
      ]),
  { key: 'actions', label: '', sortable: false },
])

const indexOf = (row: SubRow): number => rows.value.findIndex((item) => item.id === row.id)

/** Each row is a drop target while a row is dragged; the placeholder line shows where it lands. */
function dragAttrs(row: ListRow, index: number): Record<string, unknown> {
  // "Specificaties" links to the first variant that is missing.
  if (row.missing !== undefined) return row.missing === missingHere.value[0] ? { id: 'ontbrekende-varianten' } : {}
  if (row.added !== undefined) return {}
  return {
    class: order.markOf(index),
    onDragover: (event: DragEvent) => {
      order.enter(index, event)
    },
    onDrop: (event: DragEvent) => {
      order.drop(index, event)
    },
  }
}

/** The table header is the drop zone before the first row (TAK-0143); the rows handle their own drops. */
function overHeader(event: DragEvent): boolean {
  return event.target instanceof Element && event.target.closest('thead') !== null
}

function headerDragover(event: DragEvent): void {
  if (overHeader(event)) order.enterSlot(0, event)
}

function headerDrop(event: DragEvent): void {
  if (overHeader(event)) order.dropSlot(0, event)
}

/** The values in the set order: what the webshop dropdown lists. */
const previewValues = computed(() => rows.value.map((row) => valuesText(row.sub_values)).filter((text) => text !== ''))
const previewOptions = computed(() => [...new Set(previewValues.value)].map((text) => ({ value: text, label: text })))
const previewChoice = ref('')
watch(previewOptions, (options) => {
  if (!options.some((option) => option.value === previewChoice.value)) previewChoice.value = options[0]?.value ?? ''
}, { immediate: true })
</script>

<template>
  <UiCard
    title="Subartikelen"
    help="Sleep een rij aan het ⋮⋮-handvat om de volgorde te zetten: dit is de volgorde in de artikellijst en in de keuzelijst van de webshop."
  >
    <div class="sub-items">
      <div class="sub-items__head">
        <RouterLink
          class="ui-button ui-button--primary"
          :to="{ name: 'article', params: { id: 'nieuw' }, query: { groep: group.id } }"
        >
          + Nieuw subartikel
        </RouterLink>
        <UiButton @click="addOpen = true">
          + Bestaand artikel toevoegen
        </UiButton>
      </div>
      <UiAlert
        v-if="listError"
        tone="error"
      >
        {{ listError }}
      </UiAlert>
      <div class="new-numbers">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Codes van nieuwe subartikelen"
          :error="tooMany ? TOO_MANY : undefined"
        >
          <UiInput
            :id="id"
            v-model="newNumber"
            data-new-number-input
            autocomplete="off"
            placeholder="Hier plakken"
            :described-by="[describedBy, 'nieuwe-codes-melding'].filter(Boolean).join(' ')"
            :invalid="invalid"
            :disabled="sheet.saving.value"
            @paste="pasteNew"
            @keydown.enter.prevent="addTyped"
            @blur="addTyped"
          />
        </UiField>
        <p
          id="nieuwe-codes-melding"
          class="new-numbers__note"
          role="status"
        >
          {{ newNumberNote }}
        </p>
      </div>
      <p
        id="fabrikantcodes"
        class="hint"
      >
        {{ rows.length > 0 ? 'Codes van de subartikelen in de lijst: klik in het eerste vak onder Fabrikantcode en plak (Ctrl+V) een kolom uit Excel.' : 'Nog geen subartikelen.' }}
      </p>
      <p
        v-if="noNumbers"
        class="hint"
        role="status"
      >
        Geen fabrikantcodes in deze PDF gevonden.
      </p>
      <p
        v-if="series.comparing.value || series.compareError.value || series.notice.value"
        class="hint"
        role="status"
      >
        {{ series.comparing.value ? 'De nummers worden vergeleken met de PDF. Dit kan een minuut duren; je kunt gewoon verder werken.' : series.compareError.value ? `De nummers zijn niet met de PDF vergeleken: ${series.compareError.value}` : series.notice.value }}
      </p>
      <UiAlert
        v-if="series.error.value && !series.draft.value"
        tone="error"
      >
        {{ series.error.value }}
      </UiAlert>
      <div
        v-if="tickedRows.length > 0"
        class="sub-items__chosen"
      >
        <span role="status">{{ tickedRows.length }} gekozen</span>
        <UiButton
          variant="primary"
          @click="startMove(tickedRows)"
        >
          Verplaatsen
        </UiButton>
        <UiButton @click="ticked = []">
          Selectie wissen
        </UiButton>
      </div>
      <UiTable
        :columns="columns"
        :rows="listRows"
        :row-key="(row) => row.id"
        :row-attrs="dragAttrs"
        caption="Subartikelen van deze artikelgroep"
        @dragover="headerDragover"
        @drop="headerDrop"
      >
        <template #head-value>
          <UiHelp :text="OPTION_VALUE_INFO">
            {{ OPTION_VALUE_LABEL }}
          </UiHelp>
        </template>
        <template #head-number>
          <UiHelp text="De code van de fabrikant, één per artikel. Niet de EAN-code en niet de Leverancierscode.">
            Fabrikantcode
          </UiHelp>
        </template>
        <template #head-select>
          <input
            v-if="rows.length > 0"
            type="checkbox"
            class="tick"
            aria-label="Alle subartikelen kiezen"
            :checked="tickedRows.length === rows.length"
            :indeterminate="tickedRows.length > 0 && tickedRows.length < rows.length"
            @change="ticked = tickedRows.length === rows.length ? [] : rows.map((row) => row.id)"
          >
        </template>
        <template #cell-select="{ row }">
          <input
            v-if="!row.added && !row.missing"
            v-model="ticked"
            type="checkbox"
            class="tick"
            :value="row.id"
            :aria-label="`${row.code} kiezen`"
          >
        </template>
        <template #cell-handle="{ row }">
          <UiPill
            v-if="row.added"
            :tone="exists(row) ? 'neutral' : 'info'"
          >
            {{ exists(row) ? 'Bestaat al' : 'Nieuw' }}
          </UiPill>
          <UiPill
            v-else-if="row.missing"
            tone="warning"
          >
            Ontbreekt
          </UiPill>
          <span
            v-else
            class="handle"
            draggable="true"
            title="Sleep om te ordenen"
            @dragstart="order.start(indexOf(row), $event)"
            @dragend="order.end"
          >⋮⋮</span>
        </template>
        <template #cell-code="{ row }">
          <template v-if="linkedArticle(row)">
            {{ linkedArticle(row)?.code }}
          </template>
          <div
            v-else-if="row.added && hasKind"
            class="new-code"
          >
            <UiInput
              :model-value="row.added.diameter"
              autocomplete="off"
              placeholder="Diameter"
              :aria-label="`Diameter van nieuw nummer ${row.added.number}`"
              :disabled="sheet.saving.value"
              @update:model-value="sheet.change(row.added, { diameter: $event })"
            />
            <UiInput
              :model-value="row.added.thread"
              autocomplete="off"
              placeholder="Draad"
              :aria-label="`Draad van nieuw nummer ${row.added.number}`"
              :disabled="sheet.saving.value"
              @update:model-value="sheet.change(row.added, { thread: $event })"
            />
          </div>
          <div
            v-else-if="row.added"
            class="new-code"
          >
            <UiInput
              :model-value="row.added.code"
              autocomplete="off"
              placeholder="Code"
              :aria-label="`Code van nieuw nummer ${row.added.number}`"
              :disabled="sheet.saving.value"
              @update:model-value="sheet.change(row.added, { code: $event })"
            />
          </div>
          <RouterLink
            v-else-if="!row.missing"
            class="code"
            :to="{ name: 'article', params: { id: row.id } }"
          >
            {{ row.code }}
          </RouterLink>
        </template>
        <template #cell-name="{ row }">
          <template v-if="linkedArticle(row)">
            {{ linkedArticle(row)?.name }}
          </template>
          <template v-else-if="row.missing">
            {{ row.missing.name }}
          </template>
          <UiInput
            v-else-if="row.added"
            :model-value="row.added.name"
            autocomplete="off"
            :placeholder="`${group.name} ${row.added.value}`.trim()"
            :aria-label="`Naam van nieuw nummer ${row.added.number}`"
            :disabled="sheet.saving.value"
            @update:model-value="sheet.change(row.added, { name: $event })"
          />
          <UiInput
            v-else-if="isEditing(row, 'name')"
            v-model="draft"
            data-edit-input
            data-name-input
            autocomplete="off"
            :aria-label="`Naam van ${row.code}`"
            :invalid="editError !== null"
            @keydown.enter.prevent="commitEdit(row, 'name')"
            @keydown.tab.prevent="tabToValue(row)"
            @keydown.esc.prevent="cancelEdit"
            @blur="commitEdit(row, 'name')"
          />
          <button
            v-else
            type="button"
            class="value-edit name-edit"
            :title="`Naam van ${row.code} wijzigen`"
            @click="startEdit(row, 'name')"
          >
            {{ row.name }}
          </button>
          <span
            v-if="isSaved(row, 'name')"
            class="saved"
            role="status"
          >Opgeslagen</span>
          <span
            v-if="isEditing(row, 'name') && editError"
            class="value-error"
            role="alert"
          >{{ editError }}</span>
        </template>
        <template #cell-value="{ row }">
          <UiInput
            v-if="row.added"
            :model-value="row.added.value"
            autocomplete="off"
            :placeholder="OPTION_VALUE_PLACEHOLDER"
            :aria-label="`${OPTION_VALUE_LABEL} van nieuw nummer ${row.added.number}`"
            :disabled="sheet.saving.value"
            @update:model-value="sheet.change(row.added, { value: $event })"
          />
          <UiInput
            v-else-if="isEditing(row, 'value')"
            v-model="draft"
            data-edit-input
            data-value-input
            autocomplete="off"
            :placeholder="OPTION_VALUE_PLACEHOLDER"
            :aria-label="`${OPTION_VALUE_LABEL} van ${row.code}`"
            :invalid="editError !== null"
            @keydown.enter.prevent="commitEdit(row, 'value')"
            @keydown.esc.prevent="cancelEdit"
            @blur="commitEdit(row, 'value')"
          />
          <button
            v-else-if="!row.missing"
            type="button"
            class="value-edit"
            :title="`${OPTION_VALUE_LABEL} van ${row.code} wijzigen`"
            @click="startEdit(row, 'value')"
          >
            {{ valuesText(row.sub_values) || '–' }}
          </button>
          <span
            v-if="isSaved(row, 'value')"
            class="saved"
            role="status"
          >Opgeslagen</span>
          <span
            v-if="isEditing(row, 'value') && editError"
            class="value-error"
            role="alert"
          >{{ editError }}</span>
        </template>
        <template #cell-number="{ row }">
          <UiInput
            v-if="!row.missing"
            class="number"
            data-number-input
            autocomplete="off"
            :model-value="row.added ? row.added.number : sheet.numberOf(row)"
            :aria-label="row.added ? 'Fabrikantcode van nieuwe rij' : `Fabrikantcode van ${row.code}`"
            :invalid="sheet.checks.value[row.id]?.action === 'refuse'"
            :described-by="sheet.dirty.value ? `melding-${row.id}` : undefined"
            :disabled="sheet.saving.value"
            @paste="paste(row, $event)"
            @update:model-value="row.added ? sheet.change(row.added, { number: $event }) : sheet.setNumber(row.id, $event)"
          />
        </template>
        <template #cell-message="{ row }">
          <ArticleSubItemMessage
            :id="`melding-${row.id}`"
            :check="sheet.checks.value[row.id]"
            :linked="Boolean(row.added?.linkId)"
            :remark="remarkOf(row)"
            @link="row.added && sheet.change(row.added, { linkId: $event })"
            @unlink="row.added && sheet.change(row.added, { linkId: null })"
            @confirm="row.added && sheet.change(row.added, { confirmed: true })"
          />
        </template>
        <template #cell-price="{ row }">
          {{ formatCents(row.sale_price_cents) }}
        </template>
        <template #cell-status="{ row }">
          <UiPill
            :tone="row.archived ? 'neutral' : 'success'"
          >
            {{ row.archived ? 'Gearchiveerd' : 'Actief' }}
          </UiPill>
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            v-if="row.added"
            :aria-label="`Nieuwe rij ${row.added.number} verwijderen`"
            :disabled="sheet.saving.value"
            @click="sheet.remove(row.added)"
          >
            Verwijderen
          </UiButton>
          <span
            v-else-if="row.missing"
            class="missing-actions"
          >
            <UiButton
              :aria-label="`${row.missing.name} toevoegen`"
              :busy="series.busy.value && series.busyWith.value === row.missing.name"
              :disabled="series.busy.value || sheet.saving.value"
              @mousedown.prevent
              @click="series.start(row.missing)"
            >
              Toevoegen
            </UiButton>
            <UiButton
              variant="ghost"
              :aria-label="`${row.missing.name} niet voeren`"
              :disabled="series.busy.value"
              @mousedown.prevent
              @click="series.skip(row.missing)"
            >
              Niet voeren
            </UiButton>
          </span>
          <UiRowMenu
            v-else
            :label="`Acties voor ${row.code}`"
          >
            <button
              type="button"
              :aria-label="`${row.code} omhoog`"
              :disabled="indexOf(row) === 0"
              @click="order.move(indexOf(row), indexOf(row) - 1)"
            >
              Omhoog
            </button>
            <button
              type="button"
              :aria-label="`${row.code} omlaag`"
              :disabled="indexOf(row) === rows.length - 1"
              @click="order.move(indexOf(row), indexOf(row) + 1)"
            >
              Omlaag
            </button>
            <button
              type="button"
              @click="copying = row"
            >
              Kopiëren
            </button>
            <button
              type="button"
              @click="startMove([row])"
            >
              Verplaatsen
            </button>
            <button
              type="button"
              @click="detach(row)"
            >
              Losmaken
            </button>
          </UiRowMenu>
        </template>
      </UiTable>
      <details v-if="series.unstocked.value.length > 0">
        <summary>{{ series.unstocked.value.length === 1 ? '1 variant wordt' : `${String(series.unstocked.value.length)} varianten worden` }} niet gevoerd</summary>
        <ul class="unstocked">
          <li
            v-for="variant in series.unstocked.value"
            :key="variant.id"
          >
            {{ variant.name }}
            <UiButton
              variant="ghost"
              :aria-label="`${variant.name} toch voeren`"
              :disabled="series.busy.value"
              @click="series.restore(variant)"
            >
              Toch voeren
            </UiButton>
          </li>
        </ul>
      </details>
      <UiAlert
        v-if="sheet.error.value && !tooMany"
        tone="error"
      >
        {{ sheet.error.value }}
      </UiAlert>
      <div
        v-if="sheet.dirty.value"
        class="sub-items__save"
      >
        <UiButton
          variant="primary"
          :busy="sheet.saving.value"
          @mousedown.prevent
          @click="save"
        >
          Opslaan
        </UiButton>
        <UiButton
          :disabled="sheet.saving.value"
          @mousedown.prevent
          @click="cancelSheet"
        >
          Annuleren
        </UiButton>
      </div>
      <div
        v-if="previewValues.length > 0"
        class="preview"
      >
        <UiField
          v-slot="{ id }"
          label="Voorbeeld keuzelijst in de webshop"
        >
          <UiSelect
            :id="id"
            v-model="previewChoice"
            :options="previewOptions"
          />
        </UiField>
      </div>

      <ArticleSubItemCopy
        v-if="copying !== null"
        v-model:open="copyOpen"
        :group="group"
        :source="copying"
        @saved="emit('saved', $event)"
      />
    </div>
    <ArticleSeriesVariantDialog
      v-if="series.draft.value"
      v-model:title="series.draft.value.title"
      v-model:value="series.draft.value.value"
      :name="series.draft.value.name"
      :doubt="series.draft.value.doubt"
      :example="rows[0]"
      :option="group.options?.[0]?.name"
      :busy="series.busy.value"
      :error="series.error.value"
      :field-error="series.fieldError"
      @save="series.add"
      @close="series.cancel"
    />
    <ArticleToGroupDialog
      v-model:open="addOpen"
      :articles="[]"
      :fixed-group="group"
      @done="linked"
      @merge-group="startMerge"
    />
    <ArticleGroupsMergeDialog
      v-model:open="mergeOpen"
      :groups="mergeGroups"
      :preferred-keep-id="group.id"
      @done="merged"
    />
    <ArticleSubItemsMoveDialog
      v-model:open="moveOpen"
      :group="group"
      :rows="moving"
      @done="moved"
    />
  </UiCard>
</template>

<style scoped>
.sub-items {
  display: grid;
  gap: 20px;
}

.sub-items__head {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.sub-items__chosen {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
}

.tick {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.sub-items__save {
  display: flex;
  gap: 8px;
}

.sub-items :deep(#ontbrekende-varianten) {
  scroll-margin-top: 120px;
}

.missing-actions {
  display: flex;
  gap: 8px;
}

.unstocked {
  margin: 0;
  padding: 0;
  list-style: none;
}

.new-code {
  display: flex;
  gap: 6px;
  min-width: 9rem;
}

.number {
  min-width: 9rem;
}

.new-numbers {
  display: grid;
  gap: 8px;
  max-width: 480px;
  padding: 16px;
  border: 1px solid var(--color-accent);
  border-radius: 8px;
}

.new-numbers__note {
  margin: 0;
  font-size: 0.8125rem;
  overflow-wrap: anywhere;
}

.handle {
  cursor: grab;
  color: var(--color-text-muted);
  user-select: none;
}

/* The placeholder line while dragging: the rows belong to the shared table, so the rule reaches into it. */
.sub-items :deep(.drop-before > td) {
  box-shadow: inset 0 3px 0 var(--color-accent);
}

.sub-items :deep(.drop-after > td) {
  box-shadow: inset 0 -3px 0 var(--color-accent);
}

/* Text that edits in place on a click: looks like the cell text, with a dashed line on hover. */
.value-edit {
  max-width: 100%;
  min-height: 24px;
  padding: 2px 6px;
  margin-left: -6px;
  border: 1px dashed transparent;
  border-radius: 6px;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  overflow-wrap: anywhere;
  cursor: text;
}

.value-edit:hover,
.value-edit:focus-visible {
  border-color: var(--color-accent);
}

.saved {
  margin-left: 6px;
  color: var(--color-success-text, var(--color-text));
  font-size: 0.8125rem;
}

.value-error {
  display: block;
  color: var(--color-danger);
  font-size: 0.8125rem;
  white-space: normal;
}

.preview {
  max-width: 320px;
}

.hint {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
