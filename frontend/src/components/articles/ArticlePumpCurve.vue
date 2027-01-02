<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPumpCurves, readPumpCurves, savePumpCurves, type PumpCurveProposal, type PumpCurves, type PumpPoint } from '@/api/pump-curves'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import { rowKey } from '@/utils/row-key'

/**
 * Card "Pompcurve" of an article (Melding: TAK-0637): the measuring points of the pump, per sub-article for an article group.
 * Only there when the category has the switch on. "Uit PDF lezen" fills the pumps that have no points yet with a proposal
 * and marks what needs a look; nothing is stored until "Opslaan". A new sub-article gets its points by itself (Melding:
 * TAK-0668): the block waits for that, and what is not sure has "Klopt".
 */

const props = defineProps<{ articleId: string; /** How many sub-articles there are: a new one gets its points by itself. */ variants?: number }>()

interface PointText {
  flow: string
  head: string
}

const data = ref<PumpCurves | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
/** The points as typed, per article id. */
const texts = ref<Record<string, PointText[]>>({})
const original = ref<Record<string, string>>({})
/** What the last readings found, per article id; gone after saving. */
const proposals = ref<Record<string, PumpCurveProposal>>({})
const readSummary = ref('')
const notFound = ref<string[]>([])
const saving = useSubmit()
const reading = useSubmit()
const block = useDirtyBlock('Pompcurve', () => texts.value)
/** The user left the article: a reading in parts stops, every part takes one AI request of the day. */
let left = false
let timer: ReturnType<typeof setTimeout> | undefined
onBeforeUnmount(() => {
  left = true
  clearTimeout(timer)
})

const FIELDS = [
  { name: 'flow', label: 'Capaciteit (m³ per uur)' },
  { name: 'head', label: 'Opvoerhoogte (m)' },
] as const

/** How often the block looks again while the PDF is being read for a new sub-article: every 5 seconds, for 5 minutes. */
const LOOKS = 60
const LOOK_EVERY = 5000

/** At most this many pumps per reading (the limit of the server). */
const PUMPS_PER_READ = 25

const rows = computed(() => data.value?.rows ?? [])
const changedIds = computed(() => rows.value.map(({ id }) => id).filter((id) => JSON.stringify(filled(id)) !== original.value[id]))

watch(() => props.articleId, load, { immediate: true })
watch(() => props.variants, () => { void refresh(LOOKS) })

async function load(): Promise<void> {
  loadError.value = null
  try {
    fill(await fetchPumpCurves(props.articleId))
    lookAgain(LOOKS)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

/** As long as a pump waits for its points. */
function lookAgain(looks: number): void {
  clearTimeout(timer)
  if (left || looks === 0 || !rows.value.some((row) => row.pending)) return
  timer = setTimeout(() => { void refresh(looks - 1) }, LOOK_EVERY)
}

/** Takes over what the server filled in; what was typed or read here and is not saved yet stays. */
async function refresh(looks: number): Promise<void> {
  const articleId = props.articleId
  const next = await fetchPumpCurves(articleId).catch(() => null)
  if (next !== null && articleId === props.articleId && !saving.busy.value) merge(next)
  lookAgain(looks)
}

function merge(next: PumpCurves): void {
  // An empty point that was just added counts too.
  const typed = new Set([...changedIds.value, ...Object.keys(texts.value).filter((id) => (texts.value[id]?.length ?? 0) > filled(id).length)])
  data.value = next
  for (const row of next.rows) {
    if (typed.has(row.id)) continue
    texts.value[row.id] = row.points.map(asText)
    original.value[row.id] = JSON.stringify(filled(row.id))
  }
  if (typed.size === 0) block.markClean()
}

function fill(next: PumpCurves): void {
  data.value = next
  texts.value = Object.fromEntries(next.rows.map((row) => [row.id, row.points.map(asText)]))
  original.value = Object.fromEntries(next.rows.map((row) => [row.id, JSON.stringify(filled(row.id))]))
  proposals.value = {}
  readSummary.value = ''
  notFound.value = []
  block.markClean()
}

function asText(point: PumpPoint): PointText {
  return { flow: String(point.flow).replace('.', ','), head: String(point.head).replace('.', ',') }
}

/** The rows of a pump that are not empty. */
function filled(id: string): PointText[] {
  return (texts.value[id] ?? []).filter((point) => point.flow.trim() !== '' || point.head.trim() !== '')
}

function addPoint(id: string): void {
  texts.value[id] = [...(texts.value[id] ?? []), { flow: '', head: '' }]
}

function removePoint(id: string, index: number): void {
  texts.value[id]?.splice(index, 1)
  // The messages are by place in the list.
  saving.fieldErrors.value = {}
}

/** The proposal of a pump, as long as its points are still those of the proposal. */
function proposalOf(id: string): PumpCurveProposal | undefined {
  const proposal = proposals.value[id]
  return proposal !== undefined && JSON.stringify(filled(id)) === JSON.stringify(proposal.points.map(asText)) ? proposal : undefined
}

function remark(proposal: PumpCurveProposal): string {
  return proposal.status === 'row_unknown' ? 'Niet duidelijk welke rij bij deze pomp hoort. Leeg gelaten.' : proposal.doubt
}

function pumpName(row: PumpCurves['rows'][number]): string {
  return row.label || row.name
}

/** Reads the PDFs for the pumps without points; points that are there stay. */
async function readPdf(): Promise<void> {
  notice.value = null
  readSummary.value = ''
  notFound.value = []
  const empty = rows.value.filter((row) => filled(row.id).length === 0)
  if (empty.length === 0) {
    notice.value = rows.value.length === 1 ? 'Er staan al punten. Haal ze weg om opnieuw te lezen.' : 'Alle varianten hebben al punten. Haal ze bij een variant weg om die opnieuw te lezen.'
    return
  }
  const asked: typeof empty = []
  let found = 0
  await reading.run(async () => {
    for (let start = 0; start < empty.length && !left; start += PUMPS_PER_READ) {
      const part = empty.slice(start, start + PUMPS_PER_READ)
      for (const proposal of await readPumpCurves(props.articleId, part.map(({ id }) => id))) {
        // Typed while the reading was busy: that stays.
        if (!part.some(({ id }) => id === proposal.article) || filled(proposal.article).length > 0) continue
        proposals.value[proposal.article] = proposal
        texts.value[proposal.article] = proposal.points.map(asText)
        if (proposal.status === 'found') found++
      }
      asked.push(...part)
    }
  })
  // Also after an error halfway: what was read stays.
  if (asked.length === 0) return
  readSummary.value = found === 0 ? 'Geen punten gevonden om in te vullen.' : `Punten gevonden voor ${String(found)} van ${String(asked.length)} ${asked.length === 1 ? 'pomp' : 'pompen'}. Controleer ze en klik op "Opslaan"; er is nog niets opgeslagen.`
  notFound.value = asked.filter(({ id }) => proposals.value[id] === undefined && filled(id).length === 0).map(pumpName)
}

/** The points that were filled in by themselves are right, or the pump may stay empty: only that pump is saved, the rest of the block stays as it is. */
async function confirm(row: PumpCurves['rows'][number]): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    merge(await savePumpCurves(props.articleId, { [row.id]: row.points.map(({ flow, head }) => ({ flow: String(flow), head: String(head) })) }))
  })
  if (ok) notice.value = row.points.length > 0 ? `De pompcurve van ${pumpName(row)} is opgeslagen.` : `${pumpName(row)} blijft leeg.`
}

async function save(): Promise<void> {
  // The answer of a save replaces every point, so also what a reading is still filling in.
  if (reading.busy.value) return
  notice.value = null
  const curves: Record<string, PointText[]> = {}
  const unreadable: Record<string, string> = {}
  for (const id of changedIds.value) {
    // Without the empty rows a message of the server stands at the right one.
    const points = filled(id)
    texts.value[id] = points
    curves[id] = points.map((point, index) => {
      const value = { flow: '', head: '' }
      for (const { name } of FIELDS) {
        const number = readNumber(point[name])
        if (typeof number === 'string') value[name] = number
        else unreadable[`curves.${id}.${String(index)}.${name}`] = number === null ? 'Vul dit veld ook in.' : UNREADABLE_NUMBER
      }
      return value
    })
  }
  if (saving.refuse(unreadable) || Object.keys(curves).length === 0) return
  const ok = await saving.run(async () => {
    fill(await savePumpCurves(props.articleId, curves))
  })
  if (ok) notice.value = 'De pompcurve is opgeslagen.'
}
</script>

<template>
  <UiCard
    v-if="loadError !== null || data?.on"
    title="Pompcurve"
    help="Hoeveel water de pomp geeft bij welke hoogte, volgens de fabrikant. De webshop tekent er een grafiek van. Een PDF gaat vaak over de hele serie: één keer lezen vult alle varianten die nog leeg zijn. Een nieuw subartikel krijgt de punten vanzelf uit de PDF van het hoofdproduct. Zonder punten staat er geen grafiek in de webshop."
  >
    <UiAlert
      v-if="loadError !== null"
      tone="error"
    >
      De pompcurve kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiEmpty v-else-if="rows.length === 0">
      Dit artikel heeft nog geen varianten.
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
        v-if="saving.error.value ?? reading.error.value"
        tone="error"
      >
        {{ saving.error.value ?? reading.error.value }}
      </UiAlert>
      <div class="pump-read">
        <UiButton
          :busy="reading.busy.value"
          :disabled="saving.busy.value"
          @click="readPdf"
        >
          Uit PDF lezen
        </UiButton>
        <p role="status">
          {{ reading.busy.value ? 'Bezig met lezen. Dit kan een minuut duren.' : readSummary }}
        </p>
        <p
          v-if="notFound.length > 0"
          class="muted"
        >
          Niet gevonden: {{ notFound.join(', ') }}.
        </p>
      </div>

      <div class="pump-curves">
        <section
          v-for="row in rows"
          :key="row.id"
          class="pump-curve"
          :aria-label="`${pumpName(row)} ${row.code}`"
        >
          <h3
            v-if="rows.length > 1"
            class="pump-curve__name"
          >
            {{ pumpName(row) }} <span class="muted">{{ row.code }}</span>
          </h3>
          <small
            v-if="proposalOf(row.id)"
            class="pump-curve__source"
          >
            <UiPill
              v-if="remark(proposalOf(row.id)!) !== ''"
              tone="warning"
            >
              Controleer
            </UiPill>
            <span>Uit PDF {{ proposalOf(row.id)?.source }}<template v-if="proposalOf(row.id)?.row"> ({{ proposalOf(row.id)?.row }})</template>.</span>
            <span>{{ remark(proposalOf(row.id)!) }}</span>
          </small>
          <small
            v-else-if="row.pending && filled(row.id).length === 0"
            class="pump-curve__source"
            role="status"
          >
            De punten worden uit de PDF van het hoofdproduct gelezen. Dit kan een minuut duren.
          </small>
          <small
            v-else-if="row.note !== '' && !changedIds.includes(row.id)"
            class="pump-curve__source"
          >
            <UiPill tone="warning">Controleer</UiPill>
            <span>{{ row.note }}</span>
            <span v-if="row.points.length > 0">Nog niet in de webshop.</span>
            <UiButton
              :aria-label="row.points.length > 0 ? `Klopt: de punten van ${pumpName(row)}` : `Leeg laten: ${pumpName(row)}`"
              :disabled="saving.busy.value || reading.busy.value"
              @click="confirm(row)"
            >
              {{ row.points.length > 0 ? 'Klopt' : 'Leeg laten' }}
            </UiButton>
          </small>
          <div
            v-if="(texts[row.id] ?? []).length > 0"
            class="pump-curve__point pump-curve__head"
            aria-hidden="true"
          >
            <span
              v-for="field in FIELDS"
              :key="field.name"
            >{{ field.label }}</span>
          </div>
          <div
            v-for="(point, index) in texts[row.id]"
            :key="rowKey(point)"
            class="pump-curve__point"
          >
            <span
              v-for="field in FIELDS"
              :key="field.name"
            >
              <UiInput
                v-model="point[field.name]"
                inputmode="decimal"
                autocomplete="off"
                :aria-label="`${field.label}, punt ${String(index + 1)}${rows.length > 1 ? ` van ${row.code}` : ''}`"
                :invalid="saving.fieldError(`curves.${row.id}.${String(index)}.${field.name}`) !== undefined"
              />
              <small
                v-if="saving.fieldError(`curves.${row.id}.${String(index)}.${field.name}`)"
                class="pump-curve__error"
              >{{ saving.fieldError(`curves.${row.id}.${String(index)}.${field.name}`) }}</small>
            </span>
            <UiButton
              :aria-label="`Punt ${String(index + 1)} weghalen`"
              @click="removePoint(row.id, index)"
            >
              ×
            </UiButton>
          </div>
          <small
            v-if="saving.fieldError(`curves.${row.id}`)"
            class="pump-curve__error"
          >{{ saving.fieldError(`curves.${row.id}`) }}</small>
          <div>
            <UiButton @click="addPoint(row.id)">
              + Punt toevoegen
            </UiButton>
          </div>
        </section>
      </div>

      <div class="card-actions">
        <UiButton
          type="submit"
          variant="primary"
          :disabled="changedIds.length === 0 || reading.busy.value"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.pump-read {
  display: grid;
  gap: 8px;
  justify-items: start;
  margin-bottom: 16px;
}

.pump-read p {
  margin: 0;
}

.pump-read p:empty {
  display: none;
}

.pump-curves {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: 20px 24px;
  align-items: start;
}

.pump-curve {
  display: grid;
  gap: 6px;
  max-width: 440px;
}

.pump-curve__name {
  margin: 0;
  font-size: 1rem;
}

.pump-curve__source {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  align-items: center;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.pump-curve__point {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 40px;
  gap: 8px;
  align-items: start;
}

.pump-curve__head {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.pump-curve__error {
  color: var(--color-danger);
}
</style>
