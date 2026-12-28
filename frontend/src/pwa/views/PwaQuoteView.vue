<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { DEFAULT_KIND, fetchArticleFacts, QUOTE_KIND_LABELS, QUOTE_KINDS, type QuoteKind } from '@/api/quote-installation'
import {
  createQuote,
  fetchQuoteSettings,
  previewQuote,
  searchQuoteArticles,
  searchQuoteCustomers,
  type ArticleHit,
  type CustomerHit,
  type Draft,
  type DraftLine,
  type QuotePreview,
  type QuoteSettings,
} from '@/api/quotes'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import DraftNotice from '@/offline/DraftNotice.vue'
import { useDraft } from '@/offline/useDraft'
import { can, moduleOn } from '@/session'
import { formatCents } from '@/utils/money'
import { inputToPositiveQuantity } from '@/utils/quantity'

import { usePwaActions } from '../in-pwa'
import { screenAllowed } from '../pwa-screens'

/*
 * Snelle offerte in the mobile app (Melding: TAK-0036): pick a customer, add articles (at the customer's price) and
 * hours, and save it as a concept. The total comes from the API preview; finishing, the PDF and sending stay on the pc.
 * Hours only fit an Installatie quote (Melding: TAK-0360); the kind also decides the article prices.
 * `?klant=<id>&naam=<name>` (from the customer screen) picks the customer straight away.
 */
const PAUSE_MS = 300
const KINDS = QUOTE_KINDS.map((value) => ({ value, label: QUOTE_KIND_LABELS[value] }))
const route = useRoute()
const allowed = computed(() => screenAllowed('/offerte', can, moduleOn))

const settings = ref<QuoteSettings | null>(null)
const customer = ref<CustomerHit | null>(null)
const customerText = ref('')
const customerHits = ref<CustomerHit[]>([])
const kind = ref<QuoteKind>(DEFAULT_KIND)
const title = ref('')
const lines = ref<DraftLine[]>([])
const articleText = ref('')
const articleHits = ref<ArticleHit[]>([])
const hours = ref('')
const preview = ref<QuotePreview | null>(null)
const saving = ref(false)
const failure = ref('')
const saved = ref<{ number: string; total: number } | null>(null)
let customerTimer: ReturnType<typeof setTimeout> | undefined
let articleTimer: ReturnType<typeof setTimeout> | undefined
let previewTimer: ReturnType<typeof setTimeout> | undefined

/** The error text of a failed request. */
function messageOf(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.userMessage : fallback
}

function onCustomerInput(): void {
  clearTimeout(customerTimer)
  customerTimer = setTimeout(() => {
    const query = customerText.value.trim()
    if (query.length < 2) {
      customerHits.value = []
      return
    }
    searchQuoteCustomers(query).then((hits) => { customerHits.value = hits }).catch(() => { customerHits.value = [] })
  }, PAUSE_MS)
}

/** The lines still have the article prices of another customer or kind. The concept is not saved like that. */
let pricesStale = false

/** The customer and the kind both decide the price of an article: the lines follow. */
async function refreshPrices(): Promise<void> {
  const ids = lines.value.flatMap((line) => (line.article_id ? [line.article_id] : []))
  pricesStale = ids.length > 0
  if (!pricesStale) return
  const wanted = `${kind.value} ${customer.value?.id ?? ''}`
  try {
    const facts = await fetchArticleFacts(ids, customer.value?.id ?? null, kind.value)
    if (wanted !== `${kind.value} ${customer.value?.id ?? ''}`) return
    for (const line of lines.value) {
      const fact = line.article_id ? facts.get(line.article_id) : undefined
      if (fact !== undefined) line.unit_price_cents = fact.unit_price_cents
    }
    pricesStale = false
  } catch (error) {
    failure.value = messageOf(error, 'De prijzen konden niet worden bijgewerkt.')
  }
}

function setKind(value: string): void {
  kind.value = value === 'installatie' ? 'installatie' : 'handel'
  if (kind.value === 'handel') lines.value = lines.value.filter((line) => line.section !== 'arbeid')
  searchAgain()
  void refreshPrices()
}

/** Takes the customer, and its usual kind as long as nothing is on the quote yet. */
function chooseCustomer(hit: CustomerHit): void {
  customer.value = hit
  if (lines.value.length === 0) kind.value = hit.quote_kind ?? DEFAULT_KIND
  else void refreshPrices()
  searchAgain()
}

function pickCustomer(hit: CustomerHit): void {
  chooseCustomer(hit)
  customerHits.value = []
  customerText.value = ''
}

// Only the answer of the newest search counts: an older one has the prices of another customer or kind.
let searchNumber = 0

/** The hits on the screen have the prices of the previous customer or kind: they go, and the typed search runs again. */
function searchAgain(): void {
  searchNumber++
  articleHits.value = []
  onArticleInput()
}

function onArticleInput(): void {
  clearTimeout(articleTimer)
  articleTimer = setTimeout(() => {
    const query = articleText.value.trim()
    if (query.length < 2) {
      searchNumber++
      articleHits.value = []
      return
    }
    const current = ++searchNumber
    void searchQuoteArticles(query, customer.value?.id ?? null, undefined, undefined, kind.value).catch(() => []).then((hits) => {
      if (current === searchNumber) articleHits.value = hits
    })
  }, PAUSE_MS)
}

/** Adds the article as a material line of 1, at the price of the server; the same article again raises its quantity. */
function addArticle(hit: ArticleHit): void {
  const existing = lines.value.find((line) => line.article_id === hit.id)
  if (existing !== undefined) {
    existing.quantity = String(Number(existing.quantity) + 1)
    unreadable.value.delete(existing)
  }
  else lines.value.push({ article_id: hit.id, code: hit.code, description: hit.name, quantity: '1', unit: hit.unit, unit_price_cents: hit.unit_price_cents, price_manual: false, vat_rate: hit.vat_rate, section: 'materiaal' })
  searchNumber++
  articleHits.value = []
  articleText.value = ''
}

/** Adds the hours at the hourly rate of the quote settings. */
function addHours(): void {
  const value = inputToPositiveQuantity(hours.value)
  if (value === undefined) {
    failure.value = 'Vul een aantal uren groter dan 0 in.'
    return
  }
  if (settings.value === null) return
  failure.value = ''
  lines.value.push({ description: 'Arbeid', quantity: value, unit: 'uur', unit_price_cents: settings.value.hourly_rate_cents, vat_rate: settings.value.vat_rate, section: 'arbeid' })
  hours.value = ''
}

/** What was typed at a line whose quantity cannot be read; the concept is not saved while there is one. */
const unreadable = ref(new Map<DraftLine, string>())

function setQuantity(line: DraftLine, text: string): void {
  const value = inputToPositiveQuantity(text)
  if (value === undefined) {
    unreadable.value.set(line, text)
    return
  }
  unreadable.value.delete(line)
  line.quantity = value
}

function removeLine(index: number): void {
  lines.value.splice(index, 1)
}

const draft = computed<Draft>(() => ({
  customer_id: customer.value?.id ?? null,
  kind: kind.value,
  title: title.value.trim() || null,
  customer: customer.value === null ? undefined : {
    name: customer.value.company_name ?? customer.value.name,
    contact: customer.value.company_name ? customer.value.name : customer.value.contact,
    address: customer.value.address,
    email: customer.value.email,
    phone: customer.value.phone,
  },
  lines: lines.value,
}))

// The total follows the lines through the API (the frontend never calculates money).
watch(draft, () => {
  clearTimeout(previewTimer)
  if (lines.value.length === 0) {
    preview.value = null
    return
  }
  previewTimer = setTimeout(() => {
    previewQuote(draft.value).then((result) => { preview.value = result }).catch(() => { preview.value = null })
  }, PAUSE_MS)
}, { deep: true })

// The customer alone is picked again in one tap; what was put together is asked about before leaving.
const typedQuote = useDirtyBlock('Snelle offerte', () => [title.value, lines.value, hours.value])
typedQuote.markClean()

// One key per quote: a retry after a lost answer gets the first answer back instead of a second concept.
let attemptKey = crypto.randomUUID()

// Closing the app keeps the quote, with its key: a quote that did arrive then never becomes a second concept.
const kept = useDraft({
  read: () => (saved.value !== null || (title.value === '' && lines.value.length === 0 && hours.value === '')
    ? null
    : { customer: customer.value, kind: kind.value, title: title.value, lines: lines.value, hours: hours.value, key: attemptKey }),
  restore(value) {
    customer.value = value.customer
    kind.value = value.kind
    title.value = value.title
    lines.value = value.lines
    hours.value = value.hours
    attemptKey = value.key
    void refreshPrices()
  },
})

async function save(): Promise<void> {
  // A second tap while the first request runs would store the concept twice.
  if (saving.value) return
  if (customer.value === null || lines.value.length === 0) {
    failure.value = 'Kies een klant en voeg minstens één regel toe.'
    return
  }
  if (lines.value.some((line) => unreadable.value.has(line))) {
    failure.value = 'Vul bij elke regel een aantal groter dan 0 in.'
    return
  }
  saving.value = true
  if (pricesStale) await refreshPrices()
  if (pricesStale) {
    // refreshPrices shows why.
    saving.value = false
    return
  }
  try {
    const quote = await createQuote(draft.value, undefined, attemptKey)
    attemptKey = crypto.randomUUID()
    saved.value = { number: quote.number, total: quote.total_cents }
    typedQuote.markClean()
    kept.clear()
    failure.value = ''
  } catch (error) {
    failure.value = messageOf(error, 'De offerte kon niet worden opgeslagen.')
  }
  saving.value = false
}

/** Starts a new quote, after saving one or instead of the kept one. */
function again(): void {
  saved.value = null
  customer.value = null
  kind.value = DEFAULT_KIND
  title.value = ''
  lines.value = []
  hours.value = ''
  attemptKey = crypto.randomUUID()
  kept.clear()
  typedQuote.markClean()
}

usePwaActions(() => (saved.value === null
  ? [{ label: 'Concept opslaan', primary: true, disabled: saving.value || customer.value === null || lines.value.length === 0, run: () => void save() }]
  : [{ label: 'Nieuwe offerte', primary: true, run: again }]))

onMounted(async () => {
  if (!allowed.value) return
  // A quote started from a customer is kept apart, so it never turns up at another customer.
  const id = typeof route.query.klant === 'string' ? route.query.klant : ''
  const restored = kept.open(id === '' ? 'offerte' : `offerte:${id}`)
  settings.value = await fetchQuoteSettings().catch(() => null)
  const name = typeof route.query.naam === 'string' ? route.query.naam : ''
  if (restored || id === '' || name.length < 2) return
  // The customer screen passes id and name; the quote search finds the customer by name, the id picks the right one.
  const hit = (await searchQuoteCustomers(name).catch(() => [])).find((found) => found.id === id)
  if (hit !== undefined) chooseCustomer(hit)
})

onBeforeUnmount(() => {
  clearTimeout(customerTimer)
  clearTimeout(articleTimer)
  clearTimeout(previewTimer)
})
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Snelle offerte
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot offertes in de mobiele app.
    </UiAlert>
    <UiCard
      v-else-if="saved !== null"
      title="Opgeslagen"
    >
      <p>Concept {{ saved.number }} is opgeslagen ({{ formatCents(saved.total) }} incl. btw). Afmaken en versturen doe je op de pc bij Offertes.</p>
    </UiCard>
    <template v-else>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <DraftNotice
        :at="kept.restoredAt.value"
        @clear="again"
      />
      <UiCard title="Klant">
        <div
          v-if="customer !== null"
          class="pwa-chosen"
        >
          <span>
            <strong>{{ customer.company_name ?? customer.name }}</strong>
            <span
              v-if="customer.address"
              class="pwa-muted"
            >{{ customer.address }}</span>
          </span>
          <UiButton
            variant="ghost"
            @click="customer = null"
          >
            Wijzigen
          </UiButton>
        </div>
        <template v-else>
          <UiField
            v-slot="field"
            label="Klant zoeken"
          >
            <UiInput
              v-bind="field"
              v-model="customerText"
              type="search"
              autocomplete="off"
              @input="onCustomerInput"
            />
          </UiField>
          <ul
            v-if="customerHits.length > 0"
            class="pwa-items pwa-hits"
          >
            <li
              v-for="hit in customerHits"
              :key="hit.id"
            >
              <button
                type="button"
                class="pwa-item"
                @click="pickCustomer(hit)"
              >
                <span class="pwa-item-main">
                  <strong>{{ hit.company_name ?? hit.name }}</strong>
                  <span class="pwa-muted">{{ hit.address ?? '' }}</span>
                </span>
              </button>
            </li>
          </ul>
        </template>
      </UiCard>
      <UiCard title="Regels">
        <div class="pwa-form">
          <UiField
            v-slot="field"
            label="Soort"
            :hint="kind === 'handel' ? 'Alleen artikelen. Kies Installatie voor uren.' : undefined"
          >
            <UiSelect
              v-bind="field"
              :model-value="kind"
              :options="KINDS"
              @update:model-value="setKind"
            />
          </UiField>
          <UiField
            v-slot="field"
            label="Titel (optioneel)"
          >
            <UiInput
              v-bind="field"
              v-model="title"
            />
          </UiField>
          <ul
            v-if="lines.length > 0"
            class="pwa-quote-lines"
          >
            <li
              v-for="(line, index) in lines"
              :key="`${line.article_id ?? line.description}-${index}`"
            >
              <span class="pwa-quote-line-text">
                <strong>{{ line.description }}</strong>
                <span class="pwa-muted">{{ formatCents(line.unit_price_cents) }} per {{ line.unit ?? 'stuk' }}</span>
              </span>
              <input
                class="pwa-quantity"
                :value="unreadable.get(line) ?? line.quantity.replace('.', ',')"
                :aria-invalid="unreadable.has(line) ? 'true' : undefined"
                inputmode="decimal"
                :aria-label="`Aantal ${line.description}`"
                @change="setQuantity(line, ($event.target as HTMLInputElement).value)"
              >
              <button
                type="button"
                class="pwa-remove"
                :aria-label="`${line.description} weghalen`"
                @click="removeLine(index)"
              >
                ×
              </button>
            </li>
          </ul>
          <UiField
            v-slot="field"
            label="Artikel toevoegen"
          >
            <UiInput
              v-bind="field"
              v-model="articleText"
              type="search"
              placeholder="Code of naam"
              autocomplete="off"
              @input="onArticleInput"
            />
          </UiField>
          <ul
            v-if="articleHits.length > 0"
            class="pwa-items pwa-hits"
          >
            <li
              v-for="hit in articleHits"
              :key="hit.id"
            >
              <button
                type="button"
                class="pwa-item"
                @click="addArticle(hit)"
              >
                <span class="pwa-item-main">
                  <strong>{{ hit.name }}</strong>
                  <span class="pwa-muted">{{ hit.code ?? '' }}</span>
                </span>
                <span class="pwa-item-side">{{ formatCents(hit.unit_price_cents) }}</span>
              </button>
            </li>
          </ul>
          <form
            v-if="settings !== null && kind === 'installatie'"
            class="pwa-hours"
            @submit.prevent="addHours"
          >
            <UiField
              v-slot="field"
              label="Uren arbeid"
            >
              <UiInput
                v-bind="field"
                v-model="hours"
                inputmode="decimal"
              />
            </UiField>
            <UiButton type="submit">
              Toevoegen
            </UiButton>
          </form>
        </div>
      </UiCard>
      <UiCard
        v-if="preview !== null"
        title="Totaal"
      >
        <dl class="pwa-totals">
          <dt>Excl. btw</dt>
          <dd>{{ formatCents(preview.excl_cents) }}</dd>
          <dt>Btw</dt>
          <dd>{{ formatCents(preview.vat_cents) }}</dd>
          <dt><strong>Totaal</strong></dt>
          <dd><strong>{{ formatCents(preview.total_cents) }}</strong></dd>
        </dl>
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

.pwa-chosen {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
}

.pwa-chosen > span {
  display: flex;
  flex-direction: column;
  min-width: 0;
  overflow-wrap: anywhere;
}

.pwa-hits {
  margin-top: 8px;
}

.pwa-quote-lines {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pwa-quote-lines li {
  display: flex;
  gap: 8px;
  align-items: center;
}

.pwa-quote-line-text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
  overflow-wrap: anywhere;
}

.pwa-quantity {
  width: 64px;
  min-height: 44px;
  padding: 0 8px;
  font: inherit;
  text-align: right;
  border: 1px solid var(--color-border);
  border-radius: 6px;
}

.pwa-quantity[aria-invalid='true'] {
  border-color: var(--color-danger);
}

.pwa-remove {
  width: 44px;
  height: 44px;
  font-size: 22px;
  color: var(--color-text-muted);
  background: none;
  border: 0;
}

.pwa-hours {
  display: flex;
  gap: 8px;
  align-items: flex-end;
}

.pwa-hours > :first-child {
  flex: 1;
}

.pwa-totals {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 4px 16px;
  margin: 0;
}

.pwa-totals dd {
  margin: 0;
  text-align: right;
}
</style>
