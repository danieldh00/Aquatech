<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import {
  addExtra,
  decideExtras,
  fetchExtras,
  removeExtra,
  submitExtras,
  updateExtra,
  type ExtraArticle,
  type ExtraDecision,
  type ExtraInput,
  type WorkOrderExtra,
  type WorkOrderExtras,
} from '@/api/workorder-extras'
import { formatHundredths, parseHundredths, workOrderDate, type WorkOrder } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can } from '@/session'
import { centsToInput, formatCents, inputToCents, numberToInput } from '@/utils/money'

import WorkOrderArticleSearch from './WorkOrderArticleSearch.vue'
import './workorders.css'

/**
 * Meerwerk on a work order (ADR 0170), on the pc and in the mobile app: what was agreed, extra articles and hours, sending
 * them to the office, and the decision of the administrator. An installer never sees an hourly rate or project amounts;
 * the server leaves those out. A changed quantity or price is saved when the field is left.
 */
const props = defineProps<{ workOrder: WorkOrder; scan?: boolean; reloads?: number }>()
const emit = defineEmits<{ changed: []; judge: [count: number] }>()

const block = ref<WorkOrderExtras | null>(null)
const loading = useSubmit()
const working = useSubmit()
/** What stands in the fields, per line. */
const quantities = ref<Record<string, string>>({})
const prices = ref<Record<string, string>>({})
const ticked = ref<Set<string>>(new Set())
const hours = ref({ quantity: '', description: '' })
const typedHours = useDirtyBlock('Meerwerk', () => hours.value)
typedHours.markClean()
const inputError = ref<string | null>(null)

const TONES: Record<WorkOrderExtra['status'], 'neutral' | 'warning' | 'success'> = { concept: 'neutral', verstuurd: 'warning', goedgekeurd: 'success', niet_doorberekend: 'neutral' }

const agreed = computed(() => [
  ...props.workOrder.data.materials.filter((line) => line.quantity_hundredths > 0).map((line) => ({ id: line.id, text: line.description || line.code, amount: `${formatHundredths(line.quantity_hundredths)} ${line.unit}` })),
  ...props.workOrder.data.steps.filter((step) => step.hours > 0).map((step) => ({ id: step.id, text: step.title, amount: `${formatHundredths(Math.round(step.hours * 100))} uur` })),
])
const lines = computed(() => block.value?.data ?? [])
const decides = computed(() => block.value?.can_decide === true)
const drafts = computed(() => lines.value.filter((line) => line.status === 'concept').length)
const waiting = computed(() => lines.value.filter((line) => line.status === 'verstuurd').length)
// How many lines wait for this user's decision, for the next step of the work order. Also at the start: a reload mounts this card again.
watch(() => (decides.value ? waiting.value : 0), (count) => { emit('judge', count) }, { immediate: true })
const summary = computed(() => {
  const count = lines.value.length
  if (count === 0) return 'Geen meerwerk'
  const left = waiting.value > 0 ? `, ${String(waiting.value)} wacht op goedkeuring` : drafts.value > 0 ? `, ${String(drafts.value)} nog niet verstuurd` : ''
  return `${String(count)} ${count === 1 ? 'regel' : 'regels'}${left}`
})
const seesPrices = can('gegevens.artikelprijzen')

/**
 * Shows an answer of the server. Saving one line must not undo what the user did to the others in the meantime: a field with
 * other text than the server had keeps it, and a line that was unticked stays unticked.
 */
function show(next: WorkOrderExtras): void {
  const before = new Map(lines.value.map((line) => [line.id, line]))
  const field = (typedNow: string | undefined, had: string | undefined, has: string): string => (typedNow !== undefined && had === has ? typedNow : has)
  const texts = (typedNow: Record<string, string>, text: (line: WorkOrderExtra) => string): Record<string, string> => Object.fromEntries(next.data.map((line) => {
    const old = before.get(line.id)
    return [line.id, field(typedNow[line.id], old && text(old), text(line))]
  }))
  quantities.value = texts(quantities.value, (line) => numberToInput(line.quantity_hundredths))
  prices.value = texts(prices.value, (line) => centsToInput(line.unit_price_cents))
  // Whatever starts to wait for a decision is ticked, so approving everything is one click. The same for a line just added
  // after the job: it is approved, but only comes on an invoice with the button. Not next to lines of the installer that wait:
  // the decision on those is another one.
  const alone = !next.data.some((line) => line.status === 'verstuurd')
  const justAdded = (line: WorkOrderExtra): boolean => alone && block.value !== null && !before.has(line.id) && line.to_bill
  const starts = (line: WorkOrderExtra): boolean => (line.status === 'verstuurd' ? before.get(line.id)?.status !== 'verstuurd' : justAdded(line))
  const stays = (line: WorkOrderExtra): boolean => ticked.value.has(line.id) && !line.invoiced && before.get(line.id)?.status === line.status
  ticked.value = new Set(next.data.filter((line) => starts(line) || stays(line)).map((line) => line.id))
  block.value = next
}

async function load(): Promise<void> {
  const id = props.workOrder.id
  await loading.run(async () => {
    const found = await fetchExtras(id)
    if (id === props.workOrder.id) show(found)
  })
}
watch(() => props.workOrder.id, () => {
  block.value = null
  void load()
}, { immediate: true })
// A final nacalculatie closes the block; "Opnieuw laden" shows what colleagues did.
watch([() => props.workOrder.costing_final, () => props.reloads], () => void load())

let queue: Promise<unknown> = Promise.resolve()

/**
 * Runs a change and shows the block it answers with. One after the other: leaving a field saves it, and the click on a
 * button that made the user leave it must not get lost.
 */
function run(action: () => Promise<WorkOrderExtras>): Promise<boolean> {
  inputError.value = null
  const turn = queue.then(async () => {
    const ok = await working.run(async () => { show(await action()) })
    if (ok) emit('changed')
    return ok
  })
  queue = turn
  return turn
}

/** A button was pressed: its buttons wait, so a second click does not do it again. */
const pressed = ref(false)

async function press(action: () => Promise<unknown>): Promise<void> {
  if (pressed.value) return
  pressed.value = true
  await action()
  pressed.value = false
}

/** A line that may have been saved while its answer got lost: adding the same again sends the same id. */
let attempt: { key: string; id: string } | null = null

async function add(input: ExtraInput): Promise<boolean> {
  const key = JSON.stringify(input)
  if (attempt?.key !== key) attempt = { key, id: crypto.randomUUID() }
  const clientId = attempt.id
  const ok = await run(() => addExtra(props.workOrder.id, { ...input, client_id: clientId }))
  if (ok) attempt = null
  return ok
}

function addArticle(article: ExtraArticle): void {
  void press(() => add({ kind: 'artikel', article_id: article.id, quantity_hundredths: 100 }))
}

async function addHours(): Promise<void> {
  const quantity = parseHundredths(hours.value.quantity)
  if (quantity === null || quantity <= 0 || hours.value.description.trim() === '') {
    inputError.value = 'Vul het aantal uren in en wat er extra is gedaan.'
    return
  }
  if (await add({ kind: 'uren', quantity_hundredths: quantity, description: hours.value.description.trim() })) hours.value = { quantity: '', description: '' }
}

/** The quantity (and for the administrator the price) of a line as typed; null when a field holds no valid number. */
function typed(line: WorkOrderExtra): { id: string; quantity_hundredths: number; unit_price_cents?: number } | null {
  const quantity = parseHundredths(quantities.value[line.id] ?? '')
  if (quantity === null || quantity <= 0) return null
  if (!decides.value) return { id: line.id, quantity_hundredths: quantity }
  const price = inputToCents(prices.value[line.id] ?? '')
  return price === undefined || price === null ? null : { id: line.id, quantity_hundredths: quantity, unit_price_cents: price }
}

const WRONG_NUMBER = 'Vul een aantal groter dan 0 en een geldig bedrag in.'

/** Saves a line whose field was left. */
async function saveLine(line: WorkOrderExtra): Promise<void> {
  const input = typed(line)
  if (input === null) {
    inputError.value = WRONG_NUMBER
    return
  }
  await run(() => (decides.value ? decideExtras(props.workOrder.id, 'opslaan', [input]) : updateExtra(props.workOrder.id, line.id, { quantity_hundredths: input.quantity_hundredths })))
}

async function decide(decision: ExtraDecision): Promise<void> {
  const chosen = lines.value.filter((line) => ticked.value.has(line.id)).map(typed)
  const valid = chosen.filter((line) => line !== null)
  if (valid.length !== chosen.length) {
    inputError.value = WRONG_NUMBER
    return
  }
  await run(() => decideExtras(props.workOrder.id, decision, valid))
}

function toggle(id: string): void {
  const next = new Set(ticked.value)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  ticked.value = next
}

/** Whether the fields of a line are open: the installer's own drafts, or everything not invoiced for the administrator. */
function open(line: WorkOrderExtra): boolean {
  return decides.value ? !line.invoiced : line.editable
}
</script>

<template>
  <UiFoldCard
    part="meerwerk"
    title="Meerwerk"
    :summary="summary"
    :changed="typedHours.dirty.value"
    :error="(loading.error.value ?? inputError ?? working.error.value) !== null"
    right="werkorders.bewerken"
  >
    <template
      v-if="waiting > 0"
      #actions
    >
      <UiPill tone="warning">
        Wacht op goedkeuring
      </UiPill>
    </template>
    <div class="wo-stack">
      <details
        v-if="agreed.length > 0"
        class="wo-agreed"
      >
        <summary>Afgesproken in de opdracht ({{ agreed.length }})</summary>
        <ul>
          <li
            v-for="line in agreed"
            :key="line.id"
          >
            <span>{{ line.text }}</span>
            <span>{{ line.amount }}</span>
          </li>
        </ul>
      </details>
      <UiAlert
        v-if="loading.error.value"
        tone="error"
      >
        Het meerwerk kon niet worden geladen: {{ loading.error.value }}
      </UiAlert>
      <template v-if="block">
        <p
          v-if="lines.length === 0"
          class="wo-sub"
        >
          Geen meerwerk. Voeg toe wat er buiten de opdracht om is gebruikt of gedaan.
        </p>
        <ul
          v-else
          class="wo-extras"
        >
          <li
            v-for="line in lines"
            :key="line.id"
            class="wo-extra"
          >
            <input
              v-if="decides"
              type="checkbox"
              class="wo-tick"
              :checked="ticked.has(line.id)"
              :disabled="line.invoiced"
              :aria-label="`Kies ${line.description}`"
              @change="toggle(line.id)"
            >
            <div class="wo-extra__text">
              <span class="wo-name">{{ line.description }}</span>
              <span class="wo-sub">{{ [line.code, line.created_by_name, line.created_at ? workOrderDate(line.created_at) : ''].filter(Boolean).join(' · ') }}</span>
              <UiPill :tone="TONES[line.status]">
                {{ line.invoiced ? 'Op de factuur' : line.status_label }}
              </UiPill>
              <UiPill
                v-if="line.to_bill"
                tone="warning"
              >
                Nog niet op de factuur
              </UiPill>
            </div>
            <div class="wo-extra__numbers">
              <span
                v-if="open(line)"
                class="wo-extra__field"
              >
                <UiInput
                  v-model="quantities[line.id]"
                  inputmode="decimal"
                  :aria-label="`Aantal ${line.description}`"
                  @change="saveLine(line)"
                />
                {{ line.unit }}
              </span>
              <span v-else>{{ formatHundredths(line.quantity_hundredths) }} {{ line.unit }}</span>
              <span
                v-if="decides && open(line)"
                class="wo-extra__field"
              >
                × €
                <UiInput
                  v-model="prices[line.id]"
                  inputmode="decimal"
                  :aria-label="`${line.kind === 'uren' ? 'Uurtarief' : 'Prijs'} excl. btw ${line.description}`"
                  @change="saveLine(line)"
                />
              </span>
              <span v-else-if="line.kind === 'artikel' && seesPrices">× {{ formatCents(line.article_price_cents) }}</span>
              <strong v-if="block.totals">{{ formatCents(line.amount_cents) }}</strong>
              <strong v-else-if="line.kind === 'artikel' && seesPrices">{{ formatCents(line.article_amount_cents) }}</strong>
              <UiButton
                v-if="open(line)"
                variant="ghost"
                :aria-label="`${line.description} weghalen`"
                :disabled="pressed"
                @click="press(() => run(() => removeExtra(workOrder.id, line.id)))"
              >
                ×
              </UiButton>
            </div>
          </li>
        </ul>
        <dl
          v-if="block.totals && lines.length > 0"
          class="wo-costing"
        >
          <dt>Extra artikelen excl. btw</dt>
          <dd>{{ formatCents(block.totals.articles_cents) }}</dd>
          <dt>Extra uren excl. btw</dt>
          <dd>{{ formatCents(block.totals.hours_cents) }}</dd>
          <dt>Totaal excl. btw</dt>
          <dd>{{ formatCents(block.totals.total_cents) }} <span class="wo-sub">waarvan goedgekeurd {{ formatCents(block.totals.approved_cents) }}</span></dd>
        </dl>
        <p
          v-else-if="seesPrices && lines.some((line) => line.kind === 'artikel')"
          class="wo-total"
        >
          Extra artikelen excl. btw: {{ formatCents(block.article_amount_cents) }}
        </p>
        <UiAlert
          v-if="inputError ?? working.error.value"
          tone="error"
        >
          {{ inputError ?? working.error.value }}
        </UiAlert>
        <div
          v-if="decides && lines.some((line) => !line.invoiced)"
          class="wo-actions wo-actions--flush"
        >
          <UiButton
            variant="primary"
            :busy="pressed"
            :disabled="ticked.size === 0"
            @click="press(() => decide('goedkeuren'))"
          >
            Goedkeuren, op de factuur
          </UiButton>
          <UiButton
            :disabled="ticked.size === 0 || pressed"
            @click="press(() => decide('terug'))"
          >
            Terug naar installateur
          </UiButton>
          <UiButton
            :disabled="ticked.size === 0 || pressed"
            @click="press(() => decide('niet_doorberekenen'))"
          >
            Niet doorberekenen
          </UiButton>
        </div>
        <template v-if="block.can_edit">
          <WorkOrderArticleSearch
            label="+ Extra artikel"
            :work-order-id="workOrder.id"
            :scan="scan"
            @pick="addArticle"
          />
          <form
            class="wo-extra-hours"
            @submit.prevent="press(addHours)"
          >
            <UiField
              v-slot="{ id, describedBy }"
              label="+ Extra uren"
              hint="Horen bij je gewerkte dag: boek de hele dag bij Uren."
            >
              <UiInput
                :id="id"
                v-model="hours.quantity"
                inputmode="decimal"
                placeholder="bijv. 1,5"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Wat is er extra gedaan?"
            >
              <UiInput
                :id="id"
                v-model="hours.description"
                autocomplete="off"
                :described-by="describedBy"
              />
            </UiField>
            <UiButton
              type="submit"
              :disabled="pressed"
            >
              Uren toevoegen
            </UiButton>
          </form>
          <UiButton
            v-if="drafts > 0 && !decides"
            variant="primary"
            :busy="pressed"
            @click="press(() => run(() => submitExtras(workOrder.id)))"
          >
            Naar kantoor sturen
          </UiButton>
        </template>
      </template>
    </div>
  </UiFoldCard>
</template>

<style scoped>
.wo-agreed summary {
  min-height: 24px;
  font-weight: 600;
  cursor: pointer;
}

.wo-agreed ul,
.wo-extras {
  margin: 0;
  padding: 0;
  list-style: none;
}

.wo-agreed li {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 4px 0;
  overflow-wrap: anywhere;
}

.wo-agreed li > :last-child {
  flex: none;
}

.wo-extra {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 8px 12px;
  padding: 10px 0;
  border-bottom: 1px solid var(--color-border);
}

.wo-extra__text {
  display: grid;
  flex: 1 1 200px;
  gap: 4px;
  justify-items: start;
  min-width: 0;
}

.wo-extra__numbers {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.wo-extra__field {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  white-space: nowrap;
}

.wo-extra__field :deep(input) {
  width: 84px;
  text-align: right;
}

.wo-extra-hours {
  display: grid;
  grid-template-columns: 110px minmax(0, 1fr) auto;
  gap: 8px 12px;
  align-items: end;
}

.wo-actions--flush {
  margin-top: 0;
}

@media (max-width: 600px) {
  .wo-extra-hours {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
