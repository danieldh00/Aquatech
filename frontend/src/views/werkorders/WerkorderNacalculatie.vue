<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'

import {
  downloadCosting,
  fetchCosting,
  finalizeCosting,
  formatMargin,
  previewCosting,
  REVENUE_SOURCES,
  saveCosting,
  type Costing,
  type CostingKind,
  type CostingLineInput,
} from '@/api/costing'
import { ApiError } from '@/api/errors'
import type { ExtraArticle } from '@/api/workorder-extras'
import { formatHundredths, parseHundredths, workOrderDate } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { centsToInput, formatCents, inputToCents, numberToInput } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import WorkOrderArticleSearch from './WorkOrderArticleSearch.vue'

/**
 * Nacalculatie of a work order (ADR 0170), only for the administrator: planned against used, filled from the work order so
 * that nothing needs typing when it went as planned. Making it final is what books the material off stock. The figures
 * come from the server, also while typing (preview).
 */
const props = defineProps<{ workOrderId: string; version: string }>()
const emit = defineEmits<{ finalized: [] }>()

const PREVIEW_DELAY_MS = 400

/** A line as it stands on the screen, with its fields as text. */
interface Row {
  key: string
  kind: CostingKind
  articleId: string | null
  code: string
  description: string
  unit: string
  origin: string
  planned: number
  actual: string
  unitCost: string
}

/** The last answer of the server: the figures, and what the lines were filled from. */
const costing = ref<Costing | null>(null)
const rows = ref<Row[]>([])
const dirty = ref(false)
useDirtyBlock('Nacalculatie', () => dirty.value).markClean()
const loadError = ref<string | null>(null)
const inputError = ref<string | null>(null)
const saving = useSubmit()
const exporting = useSubmit()
/** Hours or material were registered while this screen had unsaved input: the server refuses its lines. */
const outdated = ref(false)
/** The line that is getting an article, or `new` for a line to add. */
const picking = ref<string | null>(null)

/** What the administrator chose per article that would come back to stock; without a choice: back, unless it was corrected since. */
const returnChoice = ref<Record<string, boolean>>({})
const returns = computed(() => (costing.value?.returns ?? []).map((line) => ({ ...line, book: returnChoice.value[line.article_id] ?? !line.corrected })))

const isFinal = computed(() => costing.value?.status === 'definitief')
const materials = computed(() => rows.value.filter((row) => row.kind !== 'overig'))
const others = computed(() => rows.value.filter((row) => row.kind === 'overig'))
const figures = computed(() => new Map((costing.value?.lines ?? []).map((line) => [line.key, line])))

const columns = [
  { key: 'description', label: 'Omschrijving', sortable: false },
  { key: 'planned', label: 'Gepland', align: 'right' as const, sortable: false },
  { key: 'actual', label: 'Werkelijk', align: 'right' as const, sortable: false },
  { key: 'diff', label: 'Verschil', align: 'right' as const, sortable: false },
  { key: 'unitCost', label: 'Kostprijs', align: 'right' as const, sortable: false },
  { key: 'cost', label: 'Kosten', align: 'right' as const, sortable: false },
]

function show(next: Costing): void {
  costing.value = next
  rows.value = next.lines.map((line) => ({
    key: line.key, kind: line.kind, articleId: line.article_id, code: line.code, description: line.description, unit: line.unit, origin: line.origin,
    planned: line.planned_hundredths, actual: numberToInput(line.actual_hundredths), unitCost: centsToInput(line.unit_cost_cents),
  }))
  dirty.value = false
  outdated.value = false
  inputError.value = null
}

async function load(): Promise<void> {
  try {
    show(await fetchCosting(props.workOrderId))
    loadError.value = null
  } catch {
    loadError.value = 'De nacalculatie kon niet worden geladen.'
  }
}
// The work order changed (hours, material, Meerwerk): take it over, unless that would throw typed input away.
watch(() => props.version, () => {
  if (dirty.value) changed()
  else void load()
}, { immediate: true })

/** The lines for the server; null while a field holds no valid number or an added line has no text. */
function input(): CostingLineInput[] | null {
  const lines: CostingLineInput[] = []
  for (const row of rows.value) {
    const actual = parseHundredths(row.actual)
    const cost = inputToCents(row.unitCost)
    if (actual === null || actual < 0 || cost === undefined) {
      inputError.value = `Vul bij ${row.description || 'de nieuwe regel'} een geldig aantal en bedrag in.`
      return null
    }
    if (row.description.trim() === '') {
      inputError.value = 'Vul bij elke toegevoegde regel een omschrijving in.'
      return null
    }
    lines.push({ key: row.key, kind: row.kind, article_id: row.articleId, description: row.description.trim(), unit: row.unit.trim(), actual_hundredths: actual, unit_cost_cents: cost })
  }
  inputError.value = null
  return lines
}

let timer: ReturnType<typeof setTimeout> | undefined
let previewNumber = 0
onBeforeUnmount(() => { clearTimeout(timer) })

/** Asks for the figures a moment after the last change. */
function changed(): void {
  dirty.value = true
  clearTimeout(timer)
  const current = ++previewNumber
  timer = setTimeout(() => {
    const lines = input()
    const basis = costing.value?.basis
    if (lines === null || basis === undefined) return
    void previewCosting(props.workOrderId, basis, lines).then((next) => {
      // Only the figures: the fields stay as typed.
      if (current === previewNumber) costing.value = next
    }).catch((error: unknown) => {
      if (current !== previewNumber) return
      if (error instanceof ApiError && error.code === 'costing_changed') outdated.value = true
      else inputError.value = error instanceof ApiError ? error.userMessage : 'De kosten konden niet worden berekend.'
    })
  }, PREVIEW_DELAY_MS)
}

async function save(final: boolean): Promise<void> {
  clearTimeout(timer)
  previewNumber++
  const lines = input()
  const from = costing.value
  if (lines === null || from === null) return
  const ok = await saving.run(async () => {
    try {
      show(await (final
        ? finalizeCosting(props.workOrderId, from, lines, returns.value.map((line) => ({ article_id: line.article_id, book: line.book })))
        : saveCosting(props.workOrderId, from, lines)))
    } catch (error) {
      // Material that comes back and was not on the screen yet: fetch it, so there is something to choose.
      if (error instanceof ApiError && error.code === 'costing_returns') changed()
      if (error instanceof ApiError && error.code === 'costing_changed') outdated.value = true
      throw error
    }
  })
  if (ok && final) emit('finalized')
}

function add(row: Pick<Row, 'kind' | 'unit'> & Partial<Row>): void {
  rows.value.push({ key: `m:${crypto.randomUUID()}`, articleId: null, code: '', description: '', origin: 'handmatig', planned: 0, actual: '1', unitCost: '', ...row })
  picking.value = null
  // Without a text there is nothing to compute yet.
  if (row.description !== undefined) changed()
  else dirty.value = true
}

function addArticle(article: ExtraArticle): void {
  add({ kind: 'materiaal', articleId: article.id, code: article.code, description: article.name, unit: article.unit })
}

/** Gives a free text line its article, so its cost and stock count. */
function link(row: Row, article: ExtraArticle): void {
  row.articleId = article.id
  row.code = article.code
  if (row.unit === '') row.unit = article.unit
  picking.value = null
  changed()
}

function remove(key: string): void {
  rows.value = rows.value.filter((row) => row.key !== key)
  changed()
}

/** The difference with the planning, in hundredths; 0 while the field holds no number. */
function difference(row: Row): number {
  const actual = parseHundredths(row.actual)
  return actual === null ? 0 : actual - row.planned
}

/** A cost price is typed where the system has none: other costs and material without an article. */
function costIsTyped(row: Row): boolean {
  return row.kind === 'overig' || (row.kind === 'materiaal' && row.articleId === null)
}

const results = computed(() => {
  const value = costing.value
  if (value === null) return []
  return [
    { key: 'materials', label: 'Materiaal', planned: value.planned.materials_cents, actual: value.cost.materials_cents },
    { key: 'labour', label: 'Uren', planned: value.planned.labour_cents, actual: value.cost.labour_cents },
    { key: 'other', label: 'Overige kosten', planned: value.planned.other_cents, actual: value.cost.other_cents },
    { key: 'total', label: 'Kosten totaal', planned: value.planned.total_cents, actual: value.cost.total_cents },
  ]
})

const summary = computed(() => (costing.value === null
  ? undefined
  : `${isFinal.value ? 'Definitief' : 'Nog niet definitief'}, marge ${formatCents(costing.value.margin_cents)}`))

async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadCosting(props.workOrderId)
    saveFile(file.blob, file.filename)
  })
}
</script>

<template>
  <UiFoldCard
    part="nacalculatie"
    title="Nacalculatie"
    :summary="summary"
    :changed="dirty"
    :error="outdated || (loadError ?? inputError ?? saving.error.value ?? exporting.error.value) !== null"
  >
    <template #actions>
      <template v-if="costing">
        <UiPill
          class="wo-costing__pill"
          :tone="isFinal ? 'success' : 'warning'"
        >
          {{ isFinal ? 'Definitief' : 'Concept' }}
        </UiPill>
        <span
          class="wo-costing__head"
          :class="{ 'wo-costing__loss': costing.margin_cents < 0 }"
        >Marge {{ formatCents(costing.margin_cents) }} ({{ formatMargin(costing.margin_bp) }})</span>
      </template>
      <UiButton
        :disabled="costing === null || exporting.busy.value"
        @click="exportExcel"
      >
        Exporteer naar Excel
      </UiButton>
    </template>
    <UiAlert
      v-if="loadError ?? exporting.error.value"
      tone="error"
    >
      {{ loadError ?? exporting.error.value }}
    </UiAlert>
    <div
      v-if="costing"
      class="wo-stack"
    >
      <p class="wo-sub">
        <template v-if="isFinal">
          Definitief gemaakt door {{ costing.finalized_by }} op {{ workOrderDate(costing.finalized_at) }}. Een aanpassing boekt alleen het verschil op de voorraad. Een factuur die er al is, verandert niet.
        </template>
        <template v-else>
          Ingevuld vanuit de werkorder. Pas alleen aan wat anders is gegaan. Definitief maken boekt het werkelijke materiaal af van de voorraad.
        </template>
      </p>
      <UiAlert
        v-if="outdated"
        tone="warning"
      >
        De werkorder is intussen gewijzigd. Laad de nacalculatie opnieuw; wat je hier nog niet had opgeslagen vul je dan opnieuw in.
        <UiButton @click="load">
          Opnieuw laden
        </UiButton>
      </UiAlert>

      <template
        v-for="table in [
          { key: 'work', caption: 'Materiaal en uren', rows: materials, empty: 'Geen materiaal of uren.' },
          { key: 'other', caption: 'Overige kosten', rows: others, empty: 'Geen overige kosten.' },
        ]"
        :key="table.key"
      >
        <h3 class="wo-costing__title">
          {{ table.caption }}
        </h3>
        <UiTable
          :columns="columns"
          :rows="table.rows"
          :row-key="(row) => row.key"
          :caption="table.caption"
          :empty="table.empty"
        >
          <template #cell-description="{ row }">
            <template v-if="row.origin === 'handmatig' && row.articleId === null">
              <UiInput
                v-model="row.description"
                class="wo-costing__text"
                :aria-label="row.kind === 'uren' ? 'Omschrijving van de uren' : 'Omschrijving'"
                placeholder="Omschrijving"
                @update:model-value="changed"
              />
            </template>
            <span
              v-else
              class="wo-name wo-costing__description"
            >{{ row.description }}</span>
            <span class="wo-sub">{{ [row.code, row.origin === 'meerwerk' ? 'meerwerk' : '', row.origin === 'handmatig' ? 'toegevoegd' : ''].filter(Boolean).join(' · ') }}</span>
            <template v-if="row.kind === 'materiaal' && row.articleId === null">
              <WorkOrderArticleSearch
                v-if="picking === row.key"
                label="Artikel bij deze regel"
                :work-order-id="workOrderId"
                @pick="link(row, $event)"
              />
              <UiButton
                v-else
                variant="ghost"
                @click="picking = row.key"
              >
                Artikel kiezen
              </UiButton>
            </template>
          </template>
          <template #cell-planned="{ row }">
            {{ formatHundredths(row.planned) }} {{ row.unit }}
          </template>
          <template #cell-actual="{ row }">
            <UiInput
              v-model="row.actual"
              class="wo-costing__number"
              inputmode="decimal"
              :aria-label="`Werkelijk ${row.description}`"
              @update:model-value="changed"
            />
          </template>
          <template #cell-diff="{ row }">
            <span
              v-if="difference(row) !== 0"
              :class="difference(row) > 0 ? 'wo-costing__more' : 'wo-costing__less'"
            >{{ difference(row) > 0 ? '+' : '' }}{{ formatHundredths(difference(row)) }}</span>
          </template>
          <template #cell-unitCost="{ row }">
            <UiInput
              v-if="costIsTyped(row)"
              v-model="row.unitCost"
              class="wo-costing__number"
              inputmode="decimal"
              :aria-label="`Kostprijs ${row.description}`"
              @update:model-value="changed"
            />
            <template v-else>
              {{ formatCents(figures.get(row.key)?.unit_cost_cents) }}
            </template>
          </template>
          <template #cell-cost="{ row }">
            <span class="wo-costing__cost">
              {{ formatCents(figures.get(row.key)?.cost_cents) }}
              <UiButton
                v-if="row.origin === 'handmatig'"
                variant="ghost"
                :aria-label="`${row.description || 'Regel'} weghalen`"
                @click="remove(row.key)"
              >
                ×
              </UiButton>
            </span>
          </template>
        </UiTable>
        <div
          v-if="table.key === 'work'"
          class="wo-stack"
        >
          <WorkOrderArticleSearch
            v-if="picking === 'new'"
            label="Artikel toevoegen"
            :work-order-id="workOrderId"
            @pick="addArticle"
          />
          <div class="wo-actions wo-costing__add">
            <UiButton @click="picking = picking === 'new' ? null : 'new'">
              + Materiaal
            </UiButton>
            <UiButton
              v-if="picking === 'new'"
              @click="add({ kind: 'materiaal', unit: 'st' })"
            >
              Materiaal zonder artikel
            </UiButton>
            <UiButton @click="add({ kind: 'uren', unit: 'uur' })">
              + Uren
            </UiButton>
          </div>
        </div>
        <div
          v-else
          class="wo-actions wo-costing__add"
        >
          <UiButton @click="add({ kind: 'overig', unit: '' })">
            + Overige kosten
          </UiButton>
        </div>
      </template>

      <h3 class="wo-costing__title">
        Resultaat
      </h3>
      <UiTable
        :columns="[
          { key: 'label', label: 'Post', sortable: false },
          { key: 'planned', label: 'Gepland', align: 'right', sortable: false },
          { key: 'actual', label: 'Werkelijk', align: 'right', sortable: false },
        ]"
        :rows="results"
        :row-key="(row) => row.key"
        caption="Kosten, gepland en werkelijk"
      >
        <template #cell-planned="{ row }">
          {{ formatCents(row.planned) }}
        </template>
        <template #cell-actual="{ row }">
          {{ formatCents(row.actual) }}
        </template>
      </UiTable>
      <dl class="wo-costing">
        <dt>Opbrengst</dt>
        <dd>
          {{ formatCents(costing.revenue_cents) }}
          <span class="wo-sub">{{ REVENUE_SOURCES[costing.revenue_source] ?? costing.revenue_source }}<template v-if="costing.invoiced.numbers.length > 0"> ({{ costing.invoiced.numbers.join(', ') }})</template>, excl. btw</span>
        </dd>
        <dt>Kosten</dt>
        <dd>{{ formatCents(costing.cost.total_cents) }}</dd>
        <dt>Marge</dt>
        <dd :class="{ 'wo-costing__loss': costing.margin_cents < 0 }">
          <strong>{{ formatCents(costing.margin_cents) }}</strong> ({{ formatMargin(costing.margin_bp) }})
        </dd>
      </dl>
      <UiAlert
        v-if="costing.warnings.length > 0"
        tone="warning"
      >
        <p
          v-for="warning in costing.warnings"
          :key="warning"
          class="wo-costing__line"
        >
          {{ warning }}
        </p>
      </UiAlert>
      <UiAlert
        v-if="returns.length > 0"
        tone="warning"
      >
        <p class="wo-costing__line">
          Deze werkorder heeft eerder meer afgeboekt dan er is gebruikt. Wat is aangevinkt, komt bij definitief maken terug op de voorraad. Is de voorraad al met de hand gecorrigeerd? Vink het dan uit.
        </p>
        <label
          v-for="line in returns"
          :key="line.article_id"
          class="wo-check"
        >
          <input
            type="checkbox"
            :checked="line.book"
            @change="returnChoice[line.article_id] = !line.book"
          >
          <span>{{ line.code }} {{ line.name }}: {{ formatHundredths(line.quantity_hundredths) }} {{ line.unit }} terug op voorraad<template v-if="line.corrected"> (daarna is al een correctie of telling geboekt)</template></span>
        </label>
      </UiAlert>
      <UiAlert
        v-if="costing.blockers.length > 0"
        tone="info"
      >
        Nog niet definitief te maken. {{ costing.blockers.join(' ') }}
      </UiAlert>
      <UiAlert
        v-if="inputError ?? saving.error.value"
        tone="error"
      >
        {{ inputError ?? saving.error.value }}
      </UiAlert>
      <div class="wo-actions wo-costing__add">
        <UiButton
          v-if="!isFinal"
          :busy="saving.busy.value"
          :disabled="!dirty || outdated"
          @click="save(false)"
        >
          Opslaan als concept
        </UiButton>
        <UiButton
          variant="primary"
          :busy="saving.busy.value"
          :disabled="outdated || costing.blockers.length > 0 || (isFinal && !dirty)"
          @click="save(true)"
        >
          {{ isFinal ? 'Aanpassing definitief maken' : 'Definitief maken' }}
        </UiButton>
      </div>
    </div>
  </UiFoldCard>
</template>
