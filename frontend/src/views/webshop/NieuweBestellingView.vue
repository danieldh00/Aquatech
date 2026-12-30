<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  confirmEntry,
  deleteOrderDraft,
  ENTRY_SOURCES,
  ENTRY_SOURCE_LABELS,
  fetchOrderDraft,
  fetchReorder,
  parseEntryForm,
  priceEntry,
  saveOrderDraft,
  searchEntryArticles,
  searchEntryCustomers,
  type Entry,
  type EntryArticle,
  type EntryCustomer,
  type EntryForm,
  type EntryFormLine,
  type EntryInput,
  type Reorder,
} from '@/api/manualOrders'
import { calculateClassShipping, type ClassQuote } from '@/api/shippingClasses'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import ClassShippingHint from '@/components/webshop/ClassShippingHint.vue'
import { useSubmit } from '@/composables/useSubmit'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'
import { inputToInt } from '@/utils/number-input'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, webshopTabs } from './webshop-tabs'

import '../sales/sales.css'
import './web-orders.css'
import './new-order.css'

/**
 * Nieuwe bestelling (TAK-0040): an order that came in by WhatsApp, phone, mail or at the counter. Pick the customer,
 * add article lines (the price of that customer is filled in by the server; an own price is marked) or free text
 * lines, choose delivery, then save as a concept or confirm. Confirming makes a normal order VO-<year>-<number> on
 * account that reserves the free stock. Prices, stock and totals come from the API; this screen only shows them.
 */

const route = useRoute()
const router = useRouter()

/** Wait after the last keystroke before searching or pricing, so typing costs one request. */
const DELAY_MS = 350

const SHIPPING_OPTIONS = [
  { value: 'ophalen', label: 'Afhalen' },
  { value: 'dpd', label: 'Verzenden (DPD)' },
  { value: 'pallet', label: 'Verzenden (pallet)' },
  { value: 'eigen', label: 'Eigen transport' },
]
const SOURCE_OPTIONS = ENTRY_SOURCES.map((value) => ({ value, label: ENTRY_SOURCE_LABELS[value] }))
const VAT_OPTIONS = [
  { value: '21', label: '21%' },
  { value: '9', label: '9%' },
  { value: '0', label: '0%' },
]

let lineKey = 0
const form = reactive<EntryForm>({
  customer: null,
  source: 'whatsapp',
  customer_reference: '',
  contact_person: '',
  source_message: '',
  internal_note: '',
  desired_on: '',
  shipping_method: 'ophalen',
  shipping_cost: '',
  vat_shift: false,
  send_confirmation: true,
  street: '',
  house_number: '',
  postcode: '',
  city: '',
  country: 'NL',
  lines: [],
})
const draftId = ref<string | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const entry = ref<Entry | null>(null)
const priceError = ref<string | null>(null)
const pricing = ref(false)
const saving = useSubmit()
const confirming = useSubmit()
/** One key per opened form: confirming again after a lost answer gives the same order (Melding: TAK-0529). */
const requestKey = crypto.randomUUID()
const guard = provideUnsavedGuard()
// The shipping cost is left out while the classes filled it in: nobody typed that.
const typed = useDirtyBlock('Nieuwe bestelling', () => ({ ...form, shipping_cost: shippingCents.value !== null && shippingCents.value === lastClassCents ? '' : form.shipping_cost }))

const customerSearch = ref('')
const customerHits = ref<EntryCustomer[]>([])
const articleSearch = ref('')
const articleHits = ref<EntryArticle[]>([])

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

/** Debounces a search: the answer of the newest request wins. */
function searcher<T>(search: () => string, run: (text: string) => Promise<T[]>, into: (hits: T[]) => void): () => void {
  let timer: ReturnType<typeof setTimeout> | undefined
  let current = 0
  return () => {
    clearTimeout(timer)
    const text = search().trim()
    if (text.length < 2) {
      current++
      into([])
      return
    }
    timer = setTimeout(() => {
      const mine = ++current
      run(text).then((hits) => {
        if (mine === current) into(hits)
      }, () => {
        if (mine === current) into([])
      })
    }, DELAY_MS)
  }
}

const findCustomers = searcher(() => customerSearch.value, searchEntryCustomers, (hits) => { customerHits.value = hits })
const findArticles = searcher(() => articleSearch.value, searchEntryArticles, (hits) => { articleHits.value = hits })
watch(customerSearch, findCustomers)
watch(articleSearch, findArticles)

/** Choosing a customer fills in the delivery address and the contact person of the card. */
function pickCustomer(customer: EntryCustomer): void {
  form.customer = customer
  form.street = customer.address.street
  form.house_number = customer.address.house_number
  form.postcode = customer.address.postcode
  form.city = customer.address.city
  form.country = customer.address.country
  if (form.contact_person === '' && customer.contact !== null) form.contact_person = customer.contact
  customerSearch.value = ''
  customerHits.value = []
}

/** Another customer: what came from the card of the previous one goes too (Melding: TAK-0529). */
function changeCustomer(): void {
  if (form.contact_person === form.customer?.contact) form.contact_person = ''
  form.vat_shift = false
  form.customer = null
}

function addArticle(code: string, name: string): void {
  if (form.lines.some((line) => line.code?.toLowerCase() === code.toLowerCase())) return
  form.lines.push({ key: ++lineKey, code, name, qty: '1', price: '', vat_rate: '21' })
  articleSearch.value = ''
  articleHits.value = []
}

function addFreeLine(): void {
  form.lines.push({ key: ++lineKey, code: null, name: '', qty: '1', price: '', vat_rate: '21' })
}

function removeLine(line: EntryFormLine): void {
  form.lines = form.lines.filter((other) => other.key !== line.key)
}

/** The request for the server, or null while a line is not filled in correctly yet (then there is nothing to price). */
const input = computed<EntryInput | null>(() => {
  if (form.customer === null || form.lines.length === 0) return null
  const shipping = form.shipping_method === 'ophalen' || form.shipping_cost.trim() === '' ? 0 : inputToCents(form.shipping_cost)
  if (shipping === null || shipping === undefined) return null
  const lines: EntryInput['lines'] = []
  for (const line of form.lines) {
    const qty = inputToInt(line.qty)
    const price = line.price.trim() === '' ? null : inputToCents(line.price)
    if (!qty || price === undefined) return null
    if (line.code === null) {
      if (line.name.trim() === '' || price === null) return null
      lines.push({ name: line.name.trim(), qty, unit_excl_cents: price, vat_rate: Number(line.vat_rate) })
    } else {
      lines.push({ code: line.code, qty, unit_excl_cents: price })
    }
  }

  return { customer_id: form.customer.id, shipping_method: form.shipping_method, shipping_excl_cents: shipping, vat_shift: form.vat_shift, lines }
})

/** How the server will let this order be paid, in one line (ADR 0173). */
const paymentText = computed(() => {
  const payment = entry.value?.payment
  if (payment === undefined) return ''
  if (payment.method === 'rekening') return 'Betaling: op rekening, met de betaaltermijn van de klant.'
  const why = payment.reason === 'overdue' ? 'er staat een verlopen factuur open' : payment.reason === 'limit' ? 'het maximaal openstaande bedrag wordt overschreden' : 'op rekening staat niet aan op de klantkaart'
  return `Betaling: vooraf, want ${why}. Picken kan pas als de bestelling betaald is.`
})

let priceTimer: ReturnType<typeof setTimeout> | undefined
let priceRequest = 0
/** The input the shown prices belong to; while the form differs from it nothing can be confirmed. */
const pricedInput = ref<string | null>(null)
watch(input, (wanted) => {
  clearTimeout(priceTimer)
  if (wanted === null) {
    priceRequest++
    entry.value = null
    priceError.value = null
    return
  }
  priceTimer = setTimeout(() => {
    const mine = ++priceRequest
    pricing.value = true
    priceEntry(wanted).then((priced) => {
      if (mine !== priceRequest) return
      entry.value = priced
      pricedInput.value = JSON.stringify(wanted)
      priceError.value = null
    }, (error: unknown) => {
      if (mine !== priceRequest) return
      entry.value = null
      priceError.value = errorText(error)
    }).finally(() => {
      if (mine === priceRequest) pricing.value = false
    })
  }, DELAY_MS)
}, { deep: true })

/** The priced line next to a form line; lines are priced in the order of the form. */
function pricedLine(index: number): Entry['lines'][number] | undefined {
  return entry.value?.lines[index]
}

const sourceLabel: Record<string, string> = { staffel: 'staffelkorting', klant: 'klantkorting', categorie: 'categoriekorting', actie: 'actieprijs' }

const showAddress = computed(() => form.shipping_method !== 'ophalen')

// Shipping classes (Melding: TAK-0080): the class cost of the article lines fills "Verzendkosten" automatically while
// nobody typed another amount; a typed amount stays and is marked "aangepast". Pickup has no shipping cost.
const classQuote = ref<ClassQuote | null>(null)
const classError = ref<string | null>(null)
const classBusy = ref(false)
let lastClassCents: number | null = null
let classRequest = 0

/** What the class cost depends on, or null when there is nothing to calculate (pickup, no priced lines). */
const classInput = computed(() => {
  if (form.shipping_method === 'ophalen' || entry.value === null || form.customer === null) return null
  const lines = form.lines.filter((line) => line.code !== null).map((line) => ({ code: line.code ?? '', qty: inputToInt(line.qty) ?? 0 }))
  // A line still being typed (empty or not a whole quantity): nothing to calculate yet.
  if (lines.some((line) => line.qty < 1)) return null
  return {
    customer_id: form.customer.id,
    lines,
    subtotal_excl_cents: entry.value.totals.excl_cents - entry.value.totals.shipping_excl_cents,
    // A two-letter code as the order stores it; anything else (still typing, a full name) counts as abroad.
    country: /^[A-Z]{2}$/.test(form.country.trim().toUpperCase()) ? form.country.trim().toUpperCase() : (form.country.trim() === '' ? 'NL' : 'XX'),
    postcode: form.postcode.trim() === '' ? null : form.postcode.trim(),
  }
})

/** The shipping amount on the form now, in cents (null while empty or not a valid amount). */
const shippingCents = computed(() => (form.shipping_cost.trim() === '' ? null : inputToCents(form.shipping_cost) ?? null))

/** Puts the calculated class cost in the shipping field. */
function applyClassCost(): void {
  const quote = classQuote.value
  if (quote === null || !quote.active || !quote.delivery_possible) return
  lastClassCents = quote.total_excl_cents
  form.shipping_cost = centsToInput(quote.total_excl_cents)
}

// Pickup has no shipping cost: an amount filled in by the classes goes when the method becomes pickup.
watch(() => form.shipping_method, (method) => {
  if (method === 'ophalen') {
    form.shipping_cost = ''
    lastClassCents = null
  }
})

watch(() => JSON.stringify(classInput.value), () => {
  const wanted = classInput.value
  const mine = ++classRequest
  if (wanted === null) {
    classQuote.value = null
    classError.value = null
    classBusy.value = false
    return
  }
  classBusy.value = true
  calculateClassShipping('manual-order', wanted).then((quote) => {
    if (mine !== classRequest) return
    classQuote.value = quote
    classError.value = null
    // Follow the classes only while the field holds nothing or the previous calculation.
    if (shippingCents.value === null || shippingCents.value === lastClassCents) applyClassCost()
  }, (error: unknown) => {
    if (mine !== classRequest) return
    classQuote.value = null
    classError.value = errorText(error)
  }).finally(() => {
    if (mine === classRequest) classBusy.value = false
  })
})
// Only what is on the screen can be confirmed: not while the shipping cost or the prices of a change are still coming, and
// not without shipping cost because it could not be calculated (typing an amount, also 0, settles that).
const canConfirm = computed(() => entry.value !== null && endingShort.value.length === 0 && !pricing.value && !classBusy.value && (classError.value === null || shippingCents.value !== null)
  && pricedInput.value === JSON.stringify(input.value))
const shortageLines = computed(() => entry.value?.lines.filter((line) => line.backorder > 0 && line.phase_out !== true) ?? [])
/** Lines of a phased-out article with more than there is: the server refuses them (Melding: TAK-0589). */
const endingShort = computed(() => entry.value?.lines.filter((line) => line.backorder > 0 && line.phase_out === true) ?? [])

function addressInput(): { street: string; house_number: string; postcode: string; city: string; country: string } | null {
  if (!showAddress.value) return null
  return { street: form.street, house_number: form.house_number, postcode: form.postcode, city: form.city, country: form.country }
}

function nullable(text: string): string | null {
  return text.trim() === '' ? null : text.trim()
}

async function confirm(): Promise<void> {
  const wanted = input.value
  if (wanted === null) return
  await confirming.run(async () => {
    const made = await confirmEntry(wanted, {
      source: form.source,
      customer_reference: nullable(form.customer_reference),
      contact_person: nullable(form.contact_person),
      desired_on: nullable(form.desired_on),
      internal_note: nullable(form.internal_note),
      source_message: nullable(form.source_message),
      send_confirmation: form.send_confirmation,
      address: addressInput(),
      draft_id: draftId.value,
    }, requestKey)
    typed.markClean()
    await router.push({ name: 'order', params: { id: made.id } })
  })
}

async function saveDraft(): Promise<boolean> {
  notice.value = null
  return saving.run(async () => {
    const saved = await saveOrderDraft({
      source: form.source,
      customer_id: form.customer?.id ?? null,
      title: form.customer?.name ?? 'Zonder klant',
      data: JSON.parse(JSON.stringify(form)) as Record<string, unknown>,
    }, draftId.value)
    draftId.value = saved.id
    typed.markClean()
    notice.value = 'Het concept is opgeslagen.'
  })
}

/** From the question on leaving: the concept is saved first; when that fails the screen stays, with the message. */
async function saveAndLeave(): Promise<void> {
  if (await saveDraft()) guard.leave()
  else guard.stay()
}

async function discardDraft(): Promise<void> {
  if (draftId.value !== null) await deleteOrderDraft(draftId.value)
  typed.markClean()
  await router.push({ name: 'orders' })
}

/** The earlier order this form was filled in from ("Opnieuw bestellen"). */
const earlier = ref<Reorder | null>(null)

/** Fills in the form from an earlier order: articles at today's price, free text lines at the price they had. */
async function fillFrom(orderId: string): Promise<void> {
  try {
    const found = await fetchReorder(orderId)
    if (found.customer !== null) pickCustomer(found.customer)
    const { street, house_number, postcode, city, country } = found.address
    Object.assign(form, { street, house_number, postcode, city, country, shipping_method: found.shipping_method })
    form.lines = found.lines.map((line) => ({
      key: ++lineKey, code: line.code ?? null, name: line.name, qty: String(line.qty),
      price: line.unit_excl_cents === undefined ? '' : centsToInput(line.unit_excl_cents), vat_rate: String(line.vat_rate ?? 21),
    }))
    earlier.value = found
  } catch (error) {
    loadError.value = `De eerdere bestelling kon niet worden geladen: ${errorText(error)}`
  }
}

onMounted(async () => {
  typed.markClean()
  if (typeof route.query.van === 'string') {
    await fillFrom(route.query.van)
    return
  }
  const wanted = route.query.concept
  if (typeof wanted !== 'string') return
  try {
    const draft = await fetchOrderDraft(wanted)
    const restored = parseEntryForm(draft.data)
    draftId.value = draft.id
    if (restored !== null) {
      Object.assign(form, restored)
      lineKey = Math.max(0, ...restored.lines.map((line) => line.key))
    }
    typed.markClean()
  } catch (error) {
    loadError.value = `Het concept kon niet worden geladen: ${errorText(error)}`
  }
})
onBeforeUnmount(() => {
  clearTimeout(priceTimer)
})
</script>

<template>
  <UiPageHeader
    title="Nieuwe bestelling"
    :subtitle="WEBSHOP_SUBTITLE"
  />
  <SalesTabs
    label="Webshopbestellingen"
    current="orders"
    :items="webshopTabs()"
  />
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="notice"
    tone="success"
  >
    {{ notice }}
  </UiAlert>
  <UiAlert
    v-if="earlier"
    tone="info"
  >
    Overgenomen van bestelling {{ earlier.number }}, met de prijzen van vandaag.
    <template v-if="earlier.customer === null">
      Kies nog de klant: de oude bestelling is niet gekoppeld aan een klant die je kunt kiezen.
    </template>
  </UiAlert>
  <UiAlert
    v-if="earlier && earlier.gone.length > 0"
    tone="warning"
  >
    Niet meer te bestellen en daarom weggelaten:
    <ul>
      <li
        v-for="line in earlier.gone"
        :key="line.code"
      >
        {{ line.qty }} × {{ line.code }} {{ line.name }}
      </li>
    </ul>
  </UiAlert>

  <div class="wo-stack">
    <UiCard title="Klant">
      <div
        v-if="form.customer"
        class="ne-customer"
      >
        <div>
          <strong>{{ form.customer.name }}</strong>
          <span class="wo-sub">{{ [form.customer.email, form.customer.phone].filter(Boolean).join(' · ') }}</span>
          <span
            v-if="form.customer.vat_number"
            class="wo-sub"
          >Btw-nummer {{ form.customer.vat_number }} ({{ form.customer.vat_valid ? 'gecontroleerd' : 'niet gecontroleerd' }})</span>
          <span
            v-if="form.customer.payment_days !== null"
            class="wo-sub"
          >Betaaltermijn {{ form.customer.payment_days }} dagen</span>
        </div>
        <UiButton @click="changeCustomer">
          Andere klant
        </UiButton>
      </div>
      <UiField
        v-else
        label="Zoek een klant"
        hint="Op naam, bedrijf, e-mail, telefoon of adres."
      >
        <template #default="slot">
          <UiInput
            :id="slot.id"
            v-model="customerSearch"
            type="search"
            autocomplete="off"
            :described-by="slot.describedBy"
          />
          <ul
            v-if="customerHits.length > 0"
            class="ne-hits"
          >
            <li
              v-for="hit in customerHits"
              :key="hit.id"
            >
              <button
                type="button"
                @click="pickCustomer(hit)"
              >
                <strong>{{ hit.name }}</strong>
                <span class="wo-sub">{{ [hit.address.postcode, hit.address.city, hit.email].filter(Boolean).join(' · ') }}</span>
              </button>
            </li>
          </ul>
        </template>
      </UiField>
      <UiFormGrid :columns="3">
        <UiField label="Bron">
          <template #default="slot">
            <UiSelect
              :id="slot.id"
              v-model="form.source"
              :options="SOURCE_OPTIONS"
            />
          </template>
        </UiField>
        <UiField label="Referentie klant">
          <template #default="slot">
            <UiInput
              :id="slot.id"
              v-model="form.customer_reference"
            />
          </template>
        </UiField>
        <UiField label="Contactpersoon">
          <template #default="slot">
            <UiInput
              :id="slot.id"
              v-model="form.contact_person"
            />
          </template>
        </UiField>
        <UiField
          class="full"
          label="Oorspronkelijk bericht"
          hint="Plak hier het bericht van de klant (alleen intern)."
        >
          <template #default="slot">
            <UiTextarea
              :id="slot.id"
              v-model="form.source_message"
              :rows="3"
              :described-by="slot.describedBy"
            />
          </template>
        </UiField>
      </UiFormGrid>
    </UiCard>

    <UiCard title="Artikelen">
      <UiField
        label="Zoek een artikel"
        hint="Op code, naam of EAN; kies een verpakking als die er is."
      >
        <template #default="slot">
          <UiInput
            :id="slot.id"
            v-model="articleSearch"
            type="search"
            autocomplete="off"
            :described-by="slot.describedBy"
          />
          <ul
            v-if="articleHits.length > 0"
            class="ne-hits"
          >
            <li
              v-for="hit in articleHits"
              :key="hit.id"
            >
              <button
                type="button"
                @click="addArticle(hit.code, hit.name)"
              >
                <strong>{{ hit.code }}</strong> {{ hit.name }}
              </button>
              <button
                v-for="packaging in hit.packagings"
                :key="packaging.code"
                type="button"
                class="ne-pack"
                @click="addArticle(packaging.code, `${hit.name} – ${packaging.name} (${String(packaging.factor)} ${hit.unit})`)"
              >
                {{ packaging.name }} ({{ packaging.factor }} {{ hit.unit }})
              </button>
            </li>
          </ul>
        </template>
      </UiField>

      <div
        v-if="form.lines.length > 0"
        class="ne-lines"
      >
        <div
          v-for="(line, index) in form.lines"
          :key="line.key"
          class="ne-line"
        >
          <div class="ne-line-name">
            <template v-if="line.code !== null">
              <strong>{{ line.code }}</strong>
              <span class="wo-sub">{{ pricedLine(index)?.name ?? line.name }}</span>
            </template>
            <UiInput
              v-else
              v-model="line.name"
              aria-label="Omschrijving"
              placeholder="Omschrijving (bijv. snijwerk)"
            />
          </div>
          <UiInput
            v-model="line.qty"
            class="ne-qty"
            inputmode="numeric"
            aria-label="Aantal"
          />
          <UiInput
            v-model="line.price"
            class="ne-price"
            inputmode="decimal"
            :aria-label="line.code === null ? 'Prijs excl. btw' : 'Eigen prijs excl. btw'"
            :placeholder="pricedLine(index)?.list_excl_cents != null ? centsToInput(pricedLine(index)?.list_excl_cents) : 'Prijs excl.'"
          />
          <UiSelect
            v-if="line.code === null"
            v-model="line.vat_rate"
            class="ne-vat"
            aria-label="Btw"
            :options="VAT_OPTIONS"
          />
          <div class="ne-line-total">
            <strong>{{ pricedLine(index) ? formatCents(pricedLine(index)?.line_excl_cents) : '–' }}</strong>
            <span
              v-if="pricedLine(index)?.overridden"
              class="wo-sub"
            >eigen prijs</span>
            <span
              v-else-if="pricedLine(index)?.price_source"
              class="wo-sub"
            >{{ sourceLabel[pricedLine(index)?.price_source ?? ''] ?? pricedLine(index)?.price_source }}</span>
            <span
              v-if="(pricedLine(index)?.backorder ?? 0) > 0"
              class="wo-sub ne-short"
            >{{ pricedLine(index)?.phase_out ? `uitlopend, nog ${String(pricedLine(index)?.available ?? 0)} vrij` : `vrij: ${String(pricedLine(index)?.available)}, ${String(pricedLine(index)?.backorder)} in backorder` }}</span>
            <span
              v-else-if="pricedLine(index)?.available != null"
              class="wo-sub"
            >vrij: {{ pricedLine(index)?.available }}</span>
          </div>
          <UiButton
            variant="ghost"
            aria-label="Regel verwijderen"
            @click="removeLine(line)"
          >
            ✕
          </UiButton>
        </div>
      </div>
      <p class="wo-note">
        Laat de prijs leeg voor de prijs van deze klant; een eigen prijs (excl. btw) wordt gemarkeerd.
      </p>
      <UiButton @click="addFreeLine">
        + Vrije regel
      </UiButton>

      <UiAlert
        v-if="priceError"
        tone="error"
      >
        {{ priceError }}
      </UiAlert>
      <div
        v-if="entry"
        class="ne-totals"
        :aria-busy="pricing ? 'true' : 'false'"
      >
        <span>Totaal excl. btw</span><strong>{{ formatCents(entry.totals.excl_cents) }}</strong>
        <span>Btw</span><strong>{{ formatCents(entry.totals.vat_cents) }}</strong>
        <span>Totaal incl. btw</span><strong>{{ formatCents(entry.totals.incl_cents) }}</strong>
      </div>
      <UiAlert
        v-if="endingShort.length > 0"
        tone="error"
      >
        {{ endingShort.map((line) => `${line.code ?? ''} (nog ${String(line.available ?? 0)})`).join(', ') }}: uitlopend en wordt niet meer besteld. Verlaag het aantal.
      </UiAlert>
      <UiAlert
        v-if="shortageLines.length > 0"
        tone="warning"
      >
        Niet alles is op voorraad: wat er vrij is wordt gereserveerd, de rest komt in backorder.
      </UiAlert>
    </UiCard>

    <UiCard title="Levering en betaling">
      <p
        v-if="paymentText"
        class="wo-note"
      >
        {{ paymentText }}
      </p>
      <UiFormGrid :columns="3">
        <UiField label="Levering">
          <template #default="slot">
            <UiSelect
              :id="slot.id"
              v-model="form.shipping_method"
              :options="SHIPPING_OPTIONS"
            />
          </template>
        </UiField>
        <UiField label="Gewenste datum">
          <template #default="slot">
            <UiInput
              :id="slot.id"
              v-model="form.desired_on"
              type="date"
            />
          </template>
        </UiField>
        <UiField
          v-if="showAddress"
          label="Verzendkosten excl. btw"
        >
          <template #default="slot">
            <UiInput
              :id="slot.id"
              v-model="form.shipping_cost"
              inputmode="decimal"
              placeholder="0,00"
            />
          </template>
        </UiField>
        <ClassShippingHint
          v-if="showAddress && (classQuote || classError)"
          class="full"
          :quote="classQuote"
          :current="shippingCents"
          :busy="classBusy"
          :error="classError"
          @recalculate="applyClassCost"
        />
        <template v-if="showAddress">
          <UiField label="Straat">
            <template #default="slot">
              <UiInput
                :id="slot.id"
                v-model="form.street"
              />
            </template>
          </UiField>
          <UiField label="Huisnummer">
            <template #default="slot">
              <UiInput
                :id="slot.id"
                v-model="form.house_number"
              />
            </template>
          </UiField>
          <UiField label="Postcode">
            <template #default="slot">
              <UiInput
                :id="slot.id"
                v-model="form.postcode"
              />
            </template>
          </UiField>
          <UiField label="Plaats">
            <template #default="slot">
              <UiInput
                :id="slot.id"
                v-model="form.city"
              />
            </template>
          </UiField>
          <UiField label="Land (2 letters)">
            <template #default="slot">
              <UiInput
                :id="slot.id"
                v-model="form.country"
              />
            </template>
          </UiField>
        </template>
      </UiFormGrid>
      <label
        v-if="entry?.business && form.customer?.vat_number"
        class="ne-check"
      >
        <input
          v-model="form.vat_shift"
          type="checkbox"
        > Btw verleggen (EU-klant met geldig btw-nummer, bezorging buiten Nederland)
      </label>
      <UiField
        label="Interne notitie"
        hint="Alleen voor jullie; de klant ziet dit niet."
      >
        <template #default="slot">
          <UiTextarea
            :id="slot.id"
            v-model="form.internal_note"
            :rows="2"
            :described-by="slot.describedBy"
          />
        </template>
      </UiField>
      <label class="ne-check">
        <input
          v-model="form.send_confirmation"
          type="checkbox"
        > Orderbevestiging mailen naar de klant
      </label>
    </UiCard>

    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <UiAlert
      v-if="confirming.error.value"
      tone="error"
    >
      {{ confirming.error.value }}
    </UiAlert>
    <div class="ne-actions">
      <UiButton
        variant="primary"
        :busy="confirming.busy.value"
        :disabled="!canConfirm"
        @click="confirm"
      >
        Bestelling bevestigen
      </UiButton>
      <UiButton
        :busy="saving.busy.value"
        @click="saveDraft"
      >
        Opslaan als concept
      </UiButton>
      <UiButton
        v-if="draftId"
        variant="danger"
        @click="discardDraft"
      >
        Concept weggooien
      </UiButton>
    </div>
  </div>

  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  >
    <template #save>
      <UiButton
        :busy="saving.busy.value"
        @click="saveAndLeave"
      >
        Opslaan als concept
      </UiButton>
    </template>
  </UnsavedChangesDialog>
</template>
