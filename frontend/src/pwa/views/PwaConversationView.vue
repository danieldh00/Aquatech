<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchOrder, formatDate } from '@/api/purchasing'
import { fetchSuppliers } from '@/api/suppliers'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { askConfirm } from '@/components/ui/ask-confirm'
import DraftNotice from '@/offline/DraftNotice.vue'
import { useDraft } from '@/offline/useDraft'
import { can, moduleOn } from '@/session'

import { REASON_LABELS, recognize, saveConversation, type Channel, type SupplierCandidate } from '../api/conversations'
import { DATE_FIELDS, DATE_LABELS, type DateField } from '@/api/order-timeline'
import { findDates, guessTopic, sentAt, TOPIC_LABELS, TOPICS, type FoundDate, type Topic } from '../conversation-text'

/*
 * Gesprek vastleggen in the mobile app (Melding: TAK-0036, screen proposal 3). The text comes from WhatsApp (Android
 * "Delen" opens /pwa/gesprek?text=…), from the Plakken button or is typed. The app proposes the supplier and its open
 * orders, finds the dates in the text and proposes which date of the order each one is; saving writes a line in the
 * logbook of the order and supplier and changes the ticked dates (the old date stays visible).
 */
const PAUSE_MS = 400
const MAX_BODY = 5000
const NO_ORDER = ''
const SKIP = ''

const route = useRoute()
const router = useRouter()

const allowed = computed(() => can('mobiel.inkoop+inkoop.bewerken') && moduleOn('voorraad'))
const text = ref('')
const typedText = useDirtyBlock('Gesprek', () => text.value)
typedText.markClean()
const channel = ref<Channel>('handmatig')
const candidates = ref<SupplierCandidate[]>([])
const supplierId = ref('')
const orderId = ref(NO_ORDER)
// What the user chose himself (or came from the order he opened) stays when the text changes; a proposal may still change.
const supplierChosen = ref(false)
const orderChosen = ref(false)
const fields = ref<string[]>([])
const topic = ref<Topic>('opmerking')
const topicTouched = ref(false)
const occurredAt = ref(localNow())
const recognizing = ref(false)
const failure = ref('')
const saving = ref(false)
const saved = ref('')
const searchText = ref('')
const searchHits = ref<{ id: string; name: string }[]>([])
// Older browsers and plain http have no clipboard API; the button then hides and long-press Plakken still works.
const canPaste = typeof navigator !== 'undefined' && 'clipboard' in navigator && typeof navigator.clipboard.readText === 'function'

let timer: ReturnType<typeof setTimeout> | undefined
let controller: AbortController | undefined
let searchTimer: ReturnType<typeof setTimeout> | undefined

const found = computed<FoundDate[]>(() => findDates(text.value))
const supplier = computed(() => candidates.value.find((candidate) => candidate.id === supplierId.value) ?? null)
const order = computed(() => supplier.value?.orders.find((entry) => entry.id === orderId.value) ?? null)
const topicOptions = TOPICS.map((value) => ({ value, label: TOPIC_LABELS[value] }))
const fieldOptions = [...DATE_FIELDS.map((field) => ({ value: field, label: DATE_LABELS[field] })), { value: SKIP, label: 'Niet gebruiken' }]
const canSave = computed(() => supplierId.value !== '' && text.value.trim() !== '' && !saving.value)

/** The message this conversation was shared with; the same address opened again is the same conversation. */
let shared = ''
const kept = useDraft({
  read: () => (text.value === '' ? null : {
    shared, text: text.value, channel: channel.value, supplierId: supplierId.value, supplierChosen: supplierChosen.value, orderId: orderId.value, orderChosen: orderChosen.value,
    topic: topic.value, topicTouched: topicTouched.value, occurredAt: occurredAt.value, fields: fields.value,
  }),
  restore(value) {
    text.value = value.text
    channel.value = value.channel
    supplierId.value = value.supplierId
    supplierChosen.value = value.supplierChosen
    orderId.value = value.orderId
    orderChosen.value = value.orderChosen
    topicTouched.value = value.topicTouched
    // The text proposes these again; what was chosen wins.
    void nextTick(() => {
      topic.value = value.topic
      occurredAt.value = value.occurredAt
      if (value.fields.length === found.value.length) fields.value = value.fields
    })
  },
})

/** Empties the screen for another conversation. */
function startOver(): void {
  text.value = ''
  candidates.value = []
  supplierId.value = ''
  supplierChosen.value = false
  orderId.value = NO_ORDER
  orderChosen.value = false
  channel.value = 'handmatig'
  topicTouched.value = false
  kept.clear()
}

/** Now as a value for a datetime-local field, in the time of the phone. */
function localNow(): string {
  const now = new Date()
  return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16)
}

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

/** The first value of a query parameter as text. */
function queryText(name: string): string {
  const value = route.query[name]
  const first = Array.isArray(value) ? value[0] : value
  return typeof first === 'string' ? first : ''
}

/** Asks the server which suppliers the text points at; keeps the chosen supplier and order when they still fit. */
async function runRecognize(chosen = ''): Promise<void> {
  controller?.abort()
  controller = new AbortController()
  recognizing.value = true
  try {
    candidates.value = await recognize(text.value.slice(0, MAX_BODY), chosen, controller.signal)
    failure.value = ''
    const known = candidates.value.find((candidate) => candidate.id === supplierId.value)
    if (known === undefined) pickSupplier(candidates.value[0]?.id ?? '')
    else if (orderChosen.value ? orderId.value !== NO_ORDER && !known.orders.some((entry) => entry.id === orderId.value) : orderId.value === NO_ORDER) pickSupplier(known.id)
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') return
    failure.value = errorText(error)
  }
  recognizing.value = false
}

/** Chooses a supplier and proposes its order: one named in the text, else its only open order, else none. */
function pickSupplier(id: string, preferredOrder = ''): void {
  supplierId.value = id
  orderChosen.value = false
  const orders = candidates.value.find((candidate) => candidate.id === id)?.orders ?? []
  const proposed = orders.find((entry) => entry.id === preferredOrder) ?? orders.find((entry) => entry.mentioned) ?? (orders.length === 1 ? orders[0] : undefined)
  orderId.value = proposed?.id ?? NO_ORDER
}

/** Proposes per found date which date of the order it is; each date of the order at most once. */
function proposeFields(): void {
  const used = new Set<string>()
  fields.value = found.value.map((date) => {
    if (used.has(date.field)) return SKIP
    used.add(date.field)
    return date.field
  })
}

function onTextChange(): void {
  clearTimeout(timer)
  timer = setTimeout(() => void runRecognize(supplierChosen.value ? supplierId.value : ''), PAUSE_MS)
}

/** Takes the text from the clipboard: the way to bring in a WhatsApp message on a phone that cannot share to the app. */
async function paste(): Promise<void> {
  try {
    const pasted = await navigator.clipboard.readText()
    if (pasted.trim() === '') return
    text.value = pasted.slice(0, MAX_BODY)
    channel.value = 'plakken'
    onTextChange()
  } catch {
    failure.value = 'Plakken mag niet. Houd het tekstvak ingedrukt en kies Plakken.'
  }
}

function onSearch(): void {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    const query = searchText.value.trim()
    if (query.length < 2) {
      searchHits.value = []
      return
    }
    void fetchSuppliers({ search: query, perPage: 8 })
      .then((page) => {
        searchHits.value = page.data.map((entry) => ({ id: entry.id, name: entry.name }))
      })
      .catch(() => {
        searchHits.value = []
      })
  }, PAUSE_MS)
}

/** A supplier picked by hand: ask the server again, so its open orders come along. */
function chooseSearched(id: string): void {
  searchText.value = ''
  searchHits.value = []
  supplierId.value = id
  supplierChosen.value = true
  orderId.value = NO_ORDER
  orderChosen.value = false
  void runRecognize(id)
}

/** The dates to change on the order: per ticked date its field, the last one wins when two pick the same field. */
function chosenDates(): Partial<Record<DateField, string>> {
  const dates: Partial<Record<DateField, string>> = {}
  if (orderId.value === NO_ORDER) return dates
  found.value.forEach((date, index) => {
    const field = fields.value[index] ?? SKIP
    if (field !== SKIP) dates[field as DateField] = date.date
  })
  return dates
}

async function save(): Promise<void> {
  if (!canSave.value) return
  saving.value = true
  failure.value = ''
  try {
    const answer = await saveConversation({
      supplierId: supplierId.value,
      orderId: orderId.value === NO_ORDER ? null : orderId.value,
      topic: topic.value,
      channel: channel.value,
      body: text.value.trim().slice(0, MAX_BODY),
      occurredAt: new Date(occurredAt.value).toISOString(),
      dates: chosenDates(),
    })
    if (answer.purchase_order_id !== null) {
      kept.clear()
      typedText.markClean()
      await router.push({ name: 'pwa-order', params: { id: answer.purchase_order_id } })
      return
    }
    saved.value = `Vastgelegd bij ${supplier.value?.name ?? 'de leverancier'}.`
    startOver()
  } catch (error) {
    failure.value = errorText(error)
  }
  saving.value = false
}

/** "Aankomst nu 12 dec 2026". */
function currentText(field: string): string {
  if (order.value === null || field === SKIP) return ''
  return `${DATE_LABELS[field as DateField]} nu ${formatDate(order.value.dates[field as DateField])}`
}

watch(found, () => {
  proposeFields()
  if (!topicTouched.value) topic.value = guessTopic(text.value, found.value)
})

watch(text, () => {
  // A new conversation hides the "saved" note of the previous one; emptying the field after saving keeps it.
  if (text.value !== '') saved.value = ''
  const stamp = sentAt(text.value)
  if (stamp !== null) occurredAt.value = stamp
})

/** A newly shared message does not push away a conversation that was still being typed: the user chooses. */
async function keepsDraft(name: string): Promise<boolean> {
  const draft = kept.peek(name)
  if (draft === null || shared === '' || draft.value.shared === shared) return true
  const replace = await askConfirm({ title: 'Nog een gesprek niet opgeslagen', text: 'Je was nog bezig met een ander gesprek. Dat vervangen door het gedeelde bericht?', confirm: 'Vervangen', cancel: 'Eerste gesprek houden' })
  if (replace) kept.remove(name)
  return !replace
}

onMounted(async () => {
  if (!allowed.value) return
  shared = [queryText('title'), queryText('text'), queryText('url')].filter((part) => part.trim() !== '').join('\n')
  const fromOrder = queryText('order')
  const name = fromOrder === '' ? 'gesprek' : `gesprek:${fromOrder}`
  if (await keepsDraft(name) && kept.open(name)) {
    await runRecognize(supplierChosen.value ? supplierId.value : '')
    return
  }
  if (shared !== '') {
    text.value = shared.slice(0, MAX_BODY)
    channel.value = 'whatsapp'
  }
  kept.open(name)
  if (fromOrder !== '') {
    try {
      const loaded = await fetchOrder(fromOrder)
      candidates.value = await recognize(text.value, loaded.supplier.id)
      pickSupplier(loaded.supplier.id, loaded.id)
      supplierChosen.value = true
      orderChosen.value = true
    } catch (error) {
      failure.value = errorText(error)
    }
    return
  }
  if (shared !== '') await runRecognize()
})

onBeforeUnmount(() => {
  clearTimeout(timer)
  clearTimeout(searchTimer)
  controller?.abort()
})
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Gesprek vastleggen
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot inkoop in de mobiele app.
    </UiAlert>
    <template v-else>
      <UiAlert
        v-if="saved"
        tone="success"
      >
        {{ saved }}
      </UiAlert>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <DraftNotice
        :at="kept.restoredAt.value"
        @clear="startOver"
      />

      <UiCard
        title="Gesprek"
        start-open
      >
        <UiField
          v-slot="{ id: fieldId, describedBy }"
          label="Gesprek"
          hint="Deel een WhatsApp-bericht naar AquaTech, plak het of typ wat er gezegd is."
        >
          <UiTextarea
            :id="fieldId"
            v-model="text"
            :described-by="describedBy"
            :maxlength="MAX_BODY"
            :rows="5"
            @update:model-value="onTextChange"
          />
        </UiField>
        <div
          v-if="canPaste"
          class="pwa-actions"
        >
          <UiButton @click="paste">
            Plakken
          </UiButton>
        </div>
      </UiCard>

      <UiCard
        title="Leverancier"
        start-open
      >
        <p
          v-if="recognizing && candidates.length === 0"
          class="pwa-muted"
        >
          Zoeken…
        </p>
        <p
          v-else-if="candidates.length === 0"
          class="pwa-muted"
        >
          Geen leverancier herkend. Zoek hem hieronder.
        </p>
        <fieldset
          v-else
          class="pwa-choices"
        >
          <legend class="hidden-label">
            Leverancier
          </legend>
          <label
            v-for="candidate in candidates"
            :key="candidate.id"
            class="pwa-choice"
          >
            <input
              type="radio"
              name="supplier"
              :value="candidate.id"
              :checked="candidate.id === supplierId"
              @change="pickSupplier(candidate.id); supplierChosen = true"
            >
            <span>
              <strong>{{ candidate.name }}</strong>
              <span class="pwa-muted">{{ candidate.reasons.map((reason) => REASON_LABELS[reason] ?? reason).join(', ') }}</span>
            </span>
          </label>
        </fieldset>
        <UiField
          v-slot="{ id: fieldId }"
          label="Andere leverancier"
        >
          <UiInput
            :id="fieldId"
            v-model="searchText"
            type="search"
            placeholder="Naam van de leverancier"
            @update:model-value="onSearch"
          />
        </UiField>
        <div
          v-if="searchHits.length > 0"
          class="pwa-hits"
        >
          <button
            v-for="hit in searchHits"
            :key="hit.id"
            type="button"
            class="pwa-hit"
            @click="chooseSearched(hit.id)"
          >
            {{ hit.name }}
          </button>
        </div>
      </UiCard>

      <UiCard
        v-if="supplier"
        title="Inkooporder"
        start-open
      >
        <fieldset class="pwa-choices">
          <legend class="hidden-label">
            Inkooporder
          </legend>
          <label
            v-for="entry in supplier.orders"
            :key="entry.id"
            class="pwa-choice"
          >
            <input
              v-model="orderId"
              type="radio"
              name="order"
              :value="entry.id"
              @change="orderChosen = true"
            >
            <span>
              <strong>{{ entry.number }}</strong>
              <span class="pwa-muted">Aankomst {{ formatDate(entry.dates.expected_on) }}<template v-if="entry.supplier_reference"> · {{ entry.supplier_reference }}</template></span>
            </span>
          </label>
          <label class="pwa-choice">
            <input
              v-model="orderId"
              type="radio"
              name="order"
              :value="NO_ORDER"
              @change="orderChosen = true"
            >
            <span><strong>Alleen leverancier</strong><span class="pwa-muted">Geen order, geen datums</span></span>
          </label>
        </fieldset>
      </UiCard>

      <UiCard
        v-if="order && found.length > 0"
        title="Datums in het gesprek"
        start-open
      >
        <div
          v-for="(date, index) in found"
          :key="`${date.index}-${date.date}`"
          class="pwa-date-row"
        >
          <UiField
            v-slot="{ id: fieldId, describedBy }"
            :label="`${date.match} → ${formatDate(date.date)}`"
            :status="currentText(fields[index] ?? SKIP)"
          >
            <UiSelect
              :id="fieldId"
              v-model="fields[index]"
              :described-by="describedBy"
              :options="fieldOptions"
            />
          </UiField>
        </div>
      </UiCard>

      <UiCard
        title="Vastleggen"
        start-open
      >
        <div class="pwa-form">
          <UiField
            v-slot="{ id: fieldId }"
            label="Soort"
          >
            <UiSelect
              :id="fieldId"
              v-model="topic"
              :options="topicOptions"
              @update:model-value="topicTouched = true"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId }"
            label="Wanneer gesproken"
          >
            <UiInput
              :id="fieldId"
              v-model="occurredAt"
              type="datetime-local"
            />
          </UiField>
          <UiButton
            variant="primary"
            :busy="saving"
            :disabled="!canSave"
            @click="save"
          >
            Opslaan
          </UiButton>
        </div>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.pwa-choices {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0 0 12px;
  padding: 0;
  border: 0;
}

.pwa-choice {
  display: flex;
  gap: 12px;
  align-items: center;
  min-height: 48px;
  padding: 8px 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: 8px;
  cursor: pointer;
}

.pwa-choice input {
  flex: none;
  width: 24px;
  height: 24px;
}

.pwa-choice > span {
  display: flex;
  flex-direction: column;
  min-width: 0;
  overflow-wrap: anywhere;
}

.pwa-hits {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin-top: 8px;
}

.pwa-hit {
  min-height: 44px;
  padding: 0 12px;
  font: inherit;
  color: var(--color-text);
  text-align: left;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 6px;
  cursor: pointer;
}

.pwa-date-row + .pwa-date-row {
  margin-top: 12px;
}

.pwa-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.pwa-muted {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}
</style>
