<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { cellText, dutchSpecTexts, fetchArticleSpecs, horsepowerFromKw, isHorsepower, lookUpArticleSpecs, readArticleSpecs, readMissingVariants, saveArticleSpecs, type CategorySpecRow, type FilledValues, type KnownSpelling, type SeriesVariants, type SpecGrid, type SpecGridRow, type SpecProposal } from '@/api/specifications'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import ArticleSpecSource from './ArticleSpecSource.vue'

/**
 * Card "Specificaties" of an article (Melding: TAK-0160): the technical attributes of its category. A loose article is
 * a two-column list; an artikelgroep is a grid with a row per sub-article and on top "Gelijk voor alle varianten" (a
 * value there counts for every sub-article without an own value, shown grey and italic). Without either, the default of the
 * category counts, shown the same way (Melding: TAK-0629). Tab/Enter move through the
 * grid, a block pasted from Excel fills the cells from the cursor on, an empty required cell is marked and an empty
 * horsepower cell is filled from kW × 1,36. "Informatie ophalen uit PDF of foto" and "Kenmerken opzoeken" (on the internet)
 * put what the AI finds in the empty cells, with the source and a doubt mark (Melding: TAK-0631); nothing is stored until "Opslaan".
 * Texts that are filled in already come along in Dutch, with what stood there (Melding: TAK-0641).
 * After the files of a main product it also finds which variants of the PDF are missing; those are shown at the
 * sub-articles (ArticleSubItems, Melding: TAK-0639).
 */

const props = defineProps<{ articleId: string }>()
/** The variants in the PDFs that the main product does not have, shown elsewhere on the screen. */
const variants = defineModel<SeriesVariants | null>('variants', { default: null })

const grid = ref<SpecGrid | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
/** Cell text per "articleId.attributeId". */
const texts = ref<Record<string, string>>({})
const original = ref<Record<string, string>>({})
const saving = useSubmit()
const reading = useSubmit()
/** What the readings found per "articleId.attributeId"; gone after saving. */
const proposals = ref<Record<string, SpecProposal>>({})
/** What stood in a cell before its text became Dutch, per "articleId.attributeId"; gone after saving. */
const before = ref<Record<string, { text: string; dutch: string }>>({})
/** Why the texts could not be put in Dutch. Apart from the error of the reading, which did succeed then. */
const dutchError = ref<string | null>(null)
/** How the last reading went; null before the first one. */
const readResult = ref<{ filled: number; asked: string[]; seen: string[]; rows: string[] } | null>(null)
const progress = ref('')
/** The user left the article: a reading in parts stops, every part takes one AI request of the day. */
let left = false
onBeforeUnmount(() => {
  left = true
})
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
  proposals.value = {}
  before.value = {}
  readResult.value = null
  block.markClean()
}

function key(articleId: string, attributeId: string): string {
  return `${articleId}.${attributeId}`
}

function heading(attribute: CategorySpecRow): string {
  return attribute.unit === '' ? attribute.name : `${attribute.name} (${attribute.unit})`
}

/** The value of "Gelijk voor alle varianten" that counts for a sub-article. */
function fromGroup(row: SpecGridRow, attribute: CategorySpecRow): string {
  if (groupRow.value === null || row.id === groupRow.value.id) return ''
  return (texts.value[key(groupRow.value.id, attribute.id)] ?? '').trim()
}

/** What an empty cell takes over: the group value for a sub-article, otherwise the default of the category. */
function inherited(row: SpecGridRow, attribute: CategorySpecRow): string {
  return fromGroup(row, attribute) || cellText(attribute, attribute.default_values)
}

/** Says where the grey value of an empty cell comes from, and shows a text in full. */
function cellTitle(row: SpecGridRow, attribute: CategorySpecRow): string | undefined {
  const error = cellError(row, attribute)
  if (error !== undefined) return error
  const text = (texts.value[key(row.id, attribute.id)] ?? '').trim()
  // The whole value, for one that is longer than its field.
  if (text !== '') return attribute.type === 'tekst' ? text : undefined
  if (inherited(row, attribute) === '') return undefined
  return fromGroup(row, attribute) === '' ? 'Standaardwaarde van de categorie' : 'Gelijk voor alle varianten'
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

/** About this many cells per request: more takes too long to wait for. */
const CELLS_PER_READ = 60

/** Attributes the row has no value for, own or from "Gelijk voor alle varianten". A default of the category is not a value of the article: there the AI may still find one. */
function emptyAttributes(row: SpecGridRow): CategorySpecRow[] {
  return attributes.value.filter((attribute) => (texts.value[key(row.id, attribute.id)] ?? '').trim() === '' && fromGroup(row, attribute) === '')
}

/** Which source the running reading uses: its button shows that it is busy. */
const readingFrom = ref<'files' | 'web'>('files')

/** The texts on the screen for these attributes, each spelling once. */
function spellings(attributeIds: string[]): KnownSpelling[] {
  const known = new Map<string, KnownSpelling>()
  for (const attribute of attributes.value.filter(({ id, type }) => type === 'tekst' && attributeIds.includes(id))) {
    for (const row of gridRows.value) {
      const value = (texts.value[key(row.id, attribute.id)] ?? '').trim()
      if (value !== '' && value.length <= 200) known.set(`${attribute.id}.${value}`, { attribute: attribute.id, value })
    }
  }
  return [...known.values()].slice(0, 300)
}

/** What counts for these variants now, also when it is not saved yet: "Type koeling motor" tells which row of a table to take (Melding: TAK-0641). */
function filledIn(articleIds: string[]): FilledValues {
  const filled: FilledValues = {}
  for (const row of gridRows.value.filter(({ id }) => articleIds.includes(id))) {
    const values = attributes.value.map((attribute) => [attribute.id, ((texts.value[key(row.id, attribute.id)] ?? '').trim() || inherited(row, attribute)).slice(0, 200)] as const)
    filled[row.id] = Object.fromEntries(values.filter(([, value]) => value !== ''))
  }
  return filled
}

/** Searches the PDFs and photos, or the internet, for the empty cells, a few variants (or attributes of one) at a time; what is filled in stays. With `only` just for those variants. */
async function readSources(from: 'files' | 'web', only?: string[]): Promise<void> {
  notice.value = null
  // Reading only an added variant leaves the choices and remarks at the other variants alone.
  const earlier = only === undefined ? null : readResult.value
  readResult.value = earlier
  readingFrom.value = from
  // A value of an earlier reading that is still in its field keeps its source; a remark at an empty field that is read again goes.
  proposals.value = Object.fromEntries(Object.entries(proposals.value).filter(([cell, { status }]) =>
    (only !== undefined && !only.includes(cell.split('.')[0] ?? '')) || (status === 'found' && (texts.value[cell] ?? '').trim() !== '')))
  const rows = (grid.value?.rows ?? []).filter((row) => (only === undefined || only.includes(row.id)) && emptyAttributes(row).length > 0)
  const wanted = attributes.value.filter((attribute) => rows.some((row) => emptyAttributes(row).includes(attribute)))
  if (rows.length === 0) {
    await makeDutch()
    notice.value = 'Alle velden zijn al ingevuld.'
    if (from === 'files' && only === undefined) await findVariants()
    return
  }
  const size = Math.min(25, Math.max(1, Math.floor(CELLS_PER_READ / wanted.length)))
  const parts: { articles: string[]; attributes: string[] }[] = []
  for (let row = 0; row < rows.length; row += size) {
    for (let column = 0; column < wanted.length; column += CELLS_PER_READ) {
      parts.push({ articles: rows.slice(row, row + size).map(({ id }) => id), attributes: wanted.slice(column, column + CELLS_PER_READ).map(({ id }) => id) })
    }
  }
  const result = { filled: earlier?.filled ?? 0, asked: [...earlier?.asked ?? []], seen: [...earlier?.seen ?? []], rows: [...earlier?.rows ?? [], ...rows.map(({ id }) => id)] }
  const [ask, busy] = from === 'files' ? [readArticleSpecs, 'Bezig met lezen'] : [lookUpArticleSpecs, 'Bezig met zoeken op internet']
  const ofSeries: SpecProposal[] = []
  await reading.run(async () => {
    for (const [index, part] of parts.entries()) {
      if (left) return
      progress.value = parts.length > 1 ? `${busy}: deel ${String(index + 1)} van ${String(parts.length)}.` : `${busy}. Dit kan een minuut duren.`
      const found = await ask(props.articleId, part.articles, part.attributes, spellings(part.attributes), filledIn(part.articles))
      result.filled += propose(found)
      ofSeries.push(...found.filter(({ series }) => series))
      result.seen.push(...found.map((proposal) => proposal.attribute))
      result.asked.push(...part.attributes)
    }
  })
  progress.value = ''
  // Last, because a variant may have its own value in a later part (Melding: TAK-0641).
  for (const row of rows) result.filled += propose(ofSeries.map((proposal) => ({ ...proposal, article: row.id })))
  // Also after an error halfway: what was read stays in the fields.
  if (result.asked.length > 0) readResult.value = result
  if (reading.error.value === null) await makeDutch()
  if (from === 'files' && only === undefined && reading.error.value === null) await findVariants()
}

/** Puts the texts on the screen in Dutch, also the ones that were saved in another language: a reading leaves those alone (Melding: TAK-0641). */
async function makeDutch(): Promise<void> {
  const shown = spellings(attributes.value.map(({ id }) => id))
  dutchError.value = null
  if (left || shown.length === 0) return
  progress.value = 'Bezig met teksten in het Nederlands zetten.'
  await reading.run(async () => {
    try {
      const { changes, problem } = await dutchSpecTexts(props.articleId, shown)
      dutchError.value = problem || null
      for (const { attribute: id, text, dutch } of changes) {
        for (const row of gridRows.value) {
          const cell = key(row.id, id)
          if ((texts.value[cell] ?? '').trim() !== text) continue
          const proposal = proposals.value[cell]
          // A value that was just read keeps its source; one that stood there shows what it was.
          if (proposal?.status === 'found' && proposal.values[0] === text) proposals.value[cell] = { ...proposal, values: [dutch] }
          else before.value[cell] = { text, dutch }
          texts.value[cell] = dutch
        }
      }
    } catch (error) {
      dutchError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  })
  progress.value = ''
}

/** What stood in a cell, as long as it still shows the Dutch text. */
function wasBefore(row: SpecGridRow | undefined, attribute: CategorySpecRow): string {
  const cell = row === undefined ? undefined : before.value[key(row.id, attribute.id)]
  return cell !== undefined && texts.value[key(row?.id ?? '', attribute.id)] === cell.dutch ? cell.text : ''
}

const madeDutch = computed(() => gridRows.value.flatMap((row) => attributes.value.filter((attribute) => wasBefore(row, attribute) !== '')).length)

/** Which variants of the PDF the main product does not have yet: a question of its own, because it looks at the whole series. */
async function findVariants(): Promise<void> {
  const group = groupRow.value
  if (left || group === null) return
  progress.value = 'Bezig met varianten vergelijken. Dit kan een minuut duren.'
  await reading.run(async () => {
    variants.value = await readMissingVariants(group.id)
  })
  progress.value = ''
}

/** Goes to the missing variants or the numbers in the list of sub-articles; its card may still be closed. */
async function showSubItems(place: 'ontbrekende-varianten' | 'fabrikantcodes'): Promise<void> {
  const row = document.getElementById(place)
  row?.closest('.ui-card')?.querySelector<HTMLElement>('.ui-card__toggle[aria-expanded="false"]')?.click()
  await nextTick()
  row?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

/** Variants whose values still have to be read: just added, or with a new manufacturer number. */
let added: string[] = []

/** Puts a new variant in the grid, next to what is typed already. */
function putRow(row: SpecGridRow): void {
  const clean = !dirty.value
  grid.value?.rows.push(row)
  for (const attribute of attributes.value) {
    texts.value[key(row.id, attribute.id)] = cellText(attribute, row.values[attribute.id])
    original.value[key(row.id, attribute.id)] = cellText(attribute, row.values[attribute.id])
  }
  if (clean) block.markClean()
}

/** The same, and reads its values from the files. */
async function addRow(row: SpecGridRow): Promise<void> {
  putRow(row)
  added.push(row.id)
  // A reading that is busy takes them along when it is done.
  if (!reading.busy.value) await readAdded()
}

async function readAdded(): Promise<void> {
  while (added.length > 0 && !left) {
    const rows = added
    added = []
    await readSources('files', rows)
  }
}

/**
 * After manufacturer numbers were saved (Melding: TAK-0643): reads the empty cells of those sub-articles from the files, also of
 * ones that are new in the list. What is typed here stays, and nothing is stored.
 */
async function readFor(articleIds: string[]): Promise<void> {
  const known = new Set((grid.value?.rows ?? []).map(({ id }) => id))
  if (articleIds.some((id) => !known.has(id))) {
    try {
      for (const row of (await fetchArticleSpecs(props.articleId)).rows) {
        if (!known.has(row.id)) putRow(row)
      }
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
      return
    }
  }
  added.push(...articleIds)
  if (!reading.busy.value) await readAdded()
}

defineExpose({ addRow, readFor })

/** The button of a source: reads it, then the variants that were added meanwhile. */
async function startReading(from: 'files' | 'web'): Promise<void> {
  await readSources(from)
  await readAdded()
}

/** Puts the values in the cells that are still empty; returns how many. */
function propose(found: SpecProposal[]): number {
  const filled: Array<{ row: SpecGridRow; attribute: CategorySpecRow }> = []
  for (const proposal of found) {
    const row = grid.value?.rows.find((candidate) => candidate.id === proposal.article)
    const attribute = attributes.value.find((candidate) => candidate.id === proposal.attribute)
    if (row === undefined || attribute === undefined || !emptyAttributes(row).includes(attribute)) continue
    proposals.value[key(row.id, attribute.id)] = proposal
    if (proposal.status !== 'found') continue
    texts.value[key(row.id, attribute.id)] = cellText(attribute, proposal.values)
    filled.push({ row, attribute })
  }
  for (const { row, attribute } of filled) afterChange(row, attribute)
  return filled.length
}

/** The proposal of a cell, as long as the cell still shows it. */
function proposalOf(row: SpecGridRow | undefined, attribute: CategorySpecRow): SpecProposal | undefined {
  if (row === undefined) return undefined
  const proposal = proposals.value[key(row.id, attribute.id)]
  const text = texts.value[key(row.id, attribute.id)] ?? ''
  if (proposal === undefined) return undefined
  return text === (proposal.status === 'found' ? cellText(attribute, proposal.values) : '') ? proposal : undefined
}

/** The fields that wait for a choice between the rows of the source. */
const choices = computed(() => gridRows.value.flatMap((row) => attributes.value.map((attribute) => proposalOf(row, attribute)).filter((proposal) => proposal?.status === 'choose')))
/** The names of those rows, for one click that fills all fields; only when there is more than one field. */
const choiceLabels = computed(() => (choices.value.length < 2 ? [] : [...new Set(choices.value.flatMap((proposal) => proposal?.options.map(({ label }) => label) ?? []))]))

/** Fills one field, or every field that has this row, with the value of the chosen row. */
function choose(label: string, only?: SpecProposal): void {
  let filled = 0
  for (const proposal of only === undefined ? choices.value : [only]) {
    const option = proposal?.options.find((candidate) => candidate.label === label)
    if (proposal === undefined || option === undefined) continue
    const { values, text, quote, converted, doubt } = option
    filled += propose([{ ...proposal, status: 'found', values, text, quote, converted, doubt, row: label, options: [] }])
  }
  if (readResult.value !== null) readResult.value.filled += filled
}

/** Says why a field stayed empty when the source did have this attribute for another variant. */
function notFoundHere(row: SpecGridRow, attribute: CategorySpecRow): boolean {
  const result = readResult.value
  return result !== null && result.rows.includes(row.id) && result.asked.includes(attribute.id) && result.seen.includes(attribute.id)
    && emptyAttributes(row).includes(attribute) && proposalOf(row, attribute) === undefined
}

/** Names of the attributes that are still empty somewhere and for which the last reading gave nothing at all. */
const notFound = computed(() => {
  const result = readResult.value
  if (result === null) return []
  return attributes.value.filter((attribute) => result.asked.includes(attribute.id) && !result.seen.includes(attribute.id)
    && (grid.value?.rows ?? []).some((row) => emptyAttributes(row).includes(attribute))).map(heading)
})

const readSummary = computed(() => {
  const result = readResult.value
  if (result === null) return ''
  const waiting = choices.value.length
  if (result.filled === 0 && waiting > 0) return `Kies bij ${String(waiting)} ${waiting === 1 ? 'veld' : 'velden'} welke rij van de bron klopt.`
  if (result.filled === 0) return 'Geen waarden gevonden om in te vullen.'
  return `${String(result.filled)} ${result.filled === 1 ? 'veld' : 'velden'} ingevuld. Controleer ze en klik op "Opslaan"; er is nog niets opgeslagen.`
})

async function save(): Promise<void> {
  // The answer of a save replaces every cell, so also what a reading is still filling in.
  if (reading.busy.value) return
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
  <UiCard
    title="Specificaties"
    help="Meerdere keuzes scheiden met ;. Een blok uit Excel plakken vult de cellen vanaf de cursor."
  >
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
        <UiAlert
          v-if="reading.error.value"
          tone="error"
        >
          {{ reading.error.value }}
        </UiAlert>
        <UiAlert
          v-if="dutchError"
          tone="error"
        >
          Niet alle teksten zijn nagekeken op Nederlands: {{ dutchError }}
        </UiAlert>
        <div class="spec-read">
          <div class="spec-read__actions">
            <UiButton
              :busy="reading.busy.value && readingFrom === 'files'"
              :disabled="saving.busy.value || reading.busy.value"
              @click="startReading('files')"
            >
              Informatie ophalen uit PDF of foto
            </UiButton>
            <UiButton
              :busy="reading.busy.value && readingFrom === 'web'"
              :disabled="saving.busy.value || reading.busy.value"
              @click="startReading('web')"
            >
              Kenmerken opzoeken
            </UiButton>
          </div>
          <p
            class="spec-read__status"
            role="status"
          >
            {{ progress || readSummary }}
          </p>
          <p
            v-if="madeDutch > 0"
            class="spec-read__status"
          >
            {{ madeDutch === 1 ? '1 tekst is' : `${String(madeDutch)} teksten zijn` }} in het Nederlands gezet. Klik op "Opslaan" om dat te bewaren.
          </p>
          <p
            v-if="notFound.length > 0"
            class="spec-read__status muted"
          >
            Niet gevonden: {{ notFound.join(', ') }}.
          </p>
        </div>
        <div
          v-if="choiceLabels.length > 0"
          class="spec-read__actions spec-read__choices"
        >
          <span>De bron heeft meer rijen per variant. Kies welke je gebruikt voor alle {{ choices.length }} velden:</span>
          <UiButton
            v-for="label in choiceLabels"
            :key="label"
            :disabled="reading.busy.value || saving.busy.value"
            @click="choose(label)"
          >
            {{ label }}
          </UiButton>
        </div>
        <p
          v-if="variants !== null && variants.missing.length > 0"
          class="spec-read__variants"
        >
          {{ variants.missing.length === 1 ? '1 variant uit de PDF staat' : `${String(variants.missing.length)} varianten uit de PDF staan` }} nog niet in het systeem. <button
            type="button"
            class="spec-read__link"
            @click="showSubItems('ontbrekende-varianten')"
          >
            Bekijk ze bij Subartikelen
          </button>
        </p>
        <p
          v-if="variants?.read_at !== undefined && variants.numbers.some((item) => item.article !== null)"
          class="spec-read__variants"
        >
          De PDF noemt ook fabrikantcodes. <button
            type="button"
            class="spec-read__link"
            @click="showSubItems('fabrikantcodes')"
          >
            Controleer ze bij Subartikelen
          </button>
        </p>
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
                    {{ row.label || row.name }} <span class="muted">{{ row.code }}</span>
                    <template v-if="row.new">
                      <UiPill
                        class="spec-grid__pill"
                        tone="info"
                      >
                        Nieuw
                      </UiPill>
                      <RouterLink
                        class="spec-grid__new"
                        :to="{ name: 'article', params: { id: row.id } }"
                      >
                        Niet in de webshop: vul code en prijs in
                      </RouterLink>
                    </template>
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
                    :title="cellTitle(row, attribute)"
                    :aria-label="`${heading(attribute)} ${rowIndex === 0 ? 'alle varianten' : row.code}`"
                    :aria-invalid="cellError(row, attribute) !== undefined"
                    autocomplete="off"
                    @change="afterChange(row, attribute)"
                    @keydown.enter="onEnter($event, rowIndex, columnIndex)"
                    @paste="onPaste($event, rowIndex, columnIndex)"
                  >
                  <ArticleSpecSource
                    :proposal="proposalOf(row, attribute)"
                    compact
                    @choose="choose($event, proposalOf(row, attribute))"
                  />
                  <small
                    v-if="wasBefore(row, attribute) !== ''"
                    class="muted spec-grid__note"
                    :title="wasBefore(row, attribute)"
                  >Was: {{ wasBefore(row, attribute) }}</small>
                  <small
                    v-if="notFoundHere(row, attribute)"
                    class="muted spec-grid__note"
                    title="Bij een andere variant wel gevonden, hier niet met zekerheid."
                  >Niet zeker gevonden</small>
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
                :placeholder="inherited(gridRows[0], attribute)"
                :title="cellTitle(gridRows[0], attribute)"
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
              <ArticleSpecSource
                :proposal="proposalOf(gridRows[0], attribute)"
                @choose="choose($event, proposalOf(gridRows[0], attribute))"
              />
              <small
                v-if="wasBefore(gridRows[0], attribute) !== ''"
                class="muted"
              >Was: {{ wasBefore(gridRows[0], attribute) }}</small>
            </dd>
          </template>
        </dl>

        <div class="card-actions">
          <UiButton
            type="submit"
            variant="primary"
            :disabled="!dirty || reading.busy.value"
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

/* The source under a value makes a row higher: the fields stay in one line. */
.spec-grid__table tbody th,
.spec-grid__table td {
  vertical-align: top;
}

.spec-grid__table tbody th {
  padding-top: 11px;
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

/* As wide as its text: a percentage of the column would squeeze a long value to the width of the heading. */
@supports (field-sizing: content) {
  .spec-grid__table .spec-grid__input {
    width: auto;
    min-width: max(90px, 100%);
    max-width: 240px;
    field-sizing: content;
  }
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

.spec-grid__pill {
  margin-left: 6px;
}

.spec-grid__new {
  display: block;
  max-width: 220px;
  font-weight: 400;
  white-space: normal;
}

.spec-grid__note {
  display: block;
  max-width: 220px;
  margin-top: 4px;
  overflow: hidden;
  text-overflow: ellipsis;
}

.spec-grid__message {
  color: var(--color-danger);
}

.spec-read {
  display: grid;
  gap: 8px;
  justify-items: start;
  margin-bottom: 16px;
}

.spec-read__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.spec-read__choices {
  align-items: center;
  margin-bottom: 16px;
}

.spec-read__variants {
  margin: 0 0 16px;
}

.spec-read__link {
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-accent);
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
}

.spec-read__status {
  margin: 0;
}

.spec-read__status:empty {
  display: none;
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
