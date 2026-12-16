<script setup lang="ts">
import { defineAsyncComponent, computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  createInvoice,
  creditInvoice,
  deleteInvoice,
  downloadInvoicePdf,
  draftOf,
  fetchCustomerProfile,
  fetchInvoice,
  fetchMailDraft,
  finalizeInvoice,
  GROUP_LABELS,
  invoiceDate,
  momentDate,
  previewInvoice,
  REVENUE_GROUPS,
  saveFile,
  sendInvoice,
  setInvoicePaid,
  statusTone,
  today,
  updateInvoice,
  VAT_RATES,
  type Draft,
  type Invoice,
  type InvoicePreview,
  type RevenueGroup,
  searchInvoiceArticles,
  type InvoiceArticleHit,
} from '@/api/invoices'
import { fetchCustomers, type Customer } from '@/api/klanten'
/** The document chain loads on its own, so its chunk stays out of the main bundle's preload map. */
const DocumentChain = defineAsyncComponent(() => import('@/components/sales/DocumentChain.vue'))
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { can } from '@/session'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

import './invoices.css'

/**
 * One invoice (ADR 0050). A draft is a form: customer, dates, lines and discount; the totals come from the server
 * (`/preview`, ADR 0016). A final invoice is read-only with its actions: PDF, mail, paid or open, credit.
 */

/** Wait after the last change before asking the server for the totals. */
const PREVIEW_DELAY_MS = 400

interface LineForm {
  key: number
  article_id: string | null
  code: string
  description: string
  quantity: string
  price: string
  unit: string
  vat_rate: string
  revenue_group: RevenueGroup
}

const route = useRoute()
const router = useRouter()

const invoice = ref<Invoice | null>(null)
useRecordLabel(() => invoice.value?.number ?? 'Concept')
const loading = ref(true)
const loadError = ref<string | null>(null)
const preview = ref<InvoicePreview | null>(null)
const notice = ref<string | null>(null)

const form = reactive({
  customer_id: null as string | null,
  name: '',
  contact: '',
  address: '',
  email: '',
  vat_number: '',
  invoice_date: today(),
  due_date: '',
  payment_days: '',
  reference: '',
  language: 'nl',
  intro: '',
  notes: '',
  prices_incl: false,
  vat_reverse_charge: false,
  discount_type: 'pct',
  discount_value: '',
  discount_note: '',
})
const lines = ref<LineForm[]>([])
let nextKey = 1
const reverseChargeAllowed = ref(false)

const saving = useSubmit()
const acting = useSubmit()

const isNew = computed(() => route.params.id === 'nieuw')
const isDraft = computed(() => isNew.value || invoice.value?.status === 'concept')
const title = computed(() => {
  if (isNew.value) return 'Nieuwe factuur'
  const current = invoice.value
  if (current === null) return 'Factuur'
  return `${current.kind === 'credit' ? 'Creditfactuur' : 'Factuur'} ${current.number ?? '(concept)'}`
})

const vatOptions = VAT_RATES.map((rate) => ({ value: String(rate), label: `${String(rate)}%` }))
const groupOptions = REVENUE_GROUPS.map((group) => ({ value: group, label: GROUP_LABELS[group] }))
const languageOptions = [{ value: 'nl', label: 'Nederlands' }, { value: 'en', label: 'Engels' }]
const discountOptions = [{ value: 'pct', label: 'Percentage' }, { value: 'amount', label: 'Bedrag excl. btw' }]

const lineColumns = [
  { key: 'code', label: 'Code' },
  { key: 'description', label: 'Omschrijving' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'unit', label: 'Eenh.' },
  { key: 'price', label: 'Prijs excl.', align: 'right' as const },
  { key: 'vat', label: 'Btw', align: 'right' as const },
  { key: 'group', label: 'Omzetgroep' },
  { key: 'amount', label: 'Totaal', sortKey: 'amount_cents', align: 'right' as const },
]

function blankLine(): LineForm {
  return { key: nextKey++, article_id: null, code: '', description: '', quantity: '1', price: '', unit: '', vat_rate: '21', revenue_group: 'producten' }
}

/** Fills the form from an invoice of the server. */
function fill(source: Invoice): void {
  const draft = draftOf(source)
  form.customer_id = draft.customer_id ?? null
  form.name = draft.customer.name ?? ''
  form.contact = draft.customer.contact ?? ''
  form.address = draft.customer.address ?? ''
  form.email = draft.customer.email ?? ''
  form.vat_number = draft.customer.vat_number ?? ''
  form.invoice_date = draft.invoice_date ?? today()
  form.due_date = draft.due_date ?? ''
  form.payment_days = draft.payment_days === null || draft.payment_days === undefined ? '' : String(draft.payment_days)
  form.reference = draft.reference ?? ''
  form.language = draft.language ?? 'nl'
  form.intro = draft.intro ?? ''
  form.notes = draft.notes ?? ''
  form.prices_incl = draft.prices_incl ?? false
  form.vat_reverse_charge = draft.vat_reverse_charge ?? false
  form.discount_type = draft.discount_type ?? 'pct'
  form.discount_value = form.discount_type === 'amount'
    ? (draft.discount_cents ? centsToInput(draft.discount_cents) : '')
    : (draft.discount_bp ? centsToInput(draft.discount_bp) : '')
  form.discount_note = draft.discount_note ?? ''
  reverseChargeAllowed.value = form.vat_reverse_charge
  lines.value = draft.lines.map((line) => ({
    key: nextKey++,
    article_id: line.article_id ?? null,
    code: line.code ?? '',
    description: line.description,
    quantity: line.quantity.replace('.', ','),
    price: centsToInput(line.unit_price_cents),
    unit: line.unit ?? '',
    vat_rate: String(line.vat_rate),
    revenue_group: line.revenue_group ?? 'producten',
  }))
}

/** A new invoice date or payment term makes the expiry date follow again: an own expiry date is cleared. */
function setInvoiceDate(value: string): void {
  form.invoice_date = value
  form.due_date = ''
}

function setPaymentDays(value: string): void {
  form.payment_days = value
  form.due_date = ''
}

/** Reads a price typed with or without a minus sign (credit lines are negative). */
function priceCents(text: string): number {
  const trimmed = text.trim()
  const negative = trimmed.startsWith('-')
  const cents = inputToCents(negative ? trimmed.slice(1) : trimmed)
  if (typeof cents !== 'number') return 0
  return negative ? -cents : cents
}

/** The form as a draft for the API; prices and discount as whole cents or basis points. */
function draft(): Draft {
  const discount = priceCents(form.discount_value)
  const days = Number.parseInt(form.payment_days, 10)
  return {
    customer_id: form.customer_id,
    invoice_date: form.invoice_date || null,
    due_date: form.due_date || null,
    payment_days: Number.isInteger(days) ? days : null,
    language: form.language === 'en' ? 'en' : 'nl',
    reference: form.reference || null,
    customer: { name: form.name, contact: form.contact || null, address: form.address || null, email: form.email || null, vat_number: form.vat_number || null },
    intro: form.intro || null,
    notes: form.notes || null,
    prices_incl: form.prices_incl,
    vat_reverse_charge: form.vat_reverse_charge,
    discount_type: form.discount_type === 'amount' ? 'amount' : 'pct',
    discount_bp: form.discount_type === 'amount' ? 0 : Math.max(0, discount),
    discount_cents: form.discount_type === 'amount' ? Math.max(0, discount) : 0,
    discount_note: form.discount_note || null,
    lines: lines.value
      .filter((line) => line.description.trim() !== '')
      .map((line) => ({
        article_id: line.article_id,
        code: line.code || null,
        description: line.description,
        quantity: line.quantity.trim() === '' ? '0' : line.quantity.trim(),
        unit: line.unit || null,
        unit_price_cents: priceCents(line.price),
        vat_rate: Number(line.vat_rate),
        revenue_group: line.revenue_group,
      })),
  }
}

// Declared before the immediate route watch below: load('nieuw') schedules a preview while the setup still runs.
let previewTimer: ReturnType<typeof setTimeout> | undefined
let previewNumber = 0

async function load(id: string): Promise<void> {
  notice.value = null
  if (id === 'nieuw') {
    invoice.value = null
    lines.value = [blankLine()]
    loading.value = false
    schedulePreview()
    return
  }
  loading.value = true
  try {
    invoice.value = await fetchInvoice(id)
    fill(invoice.value)
    loadError.value = null
  } catch (error) {
    invoice.value = null
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

watch(
  () => route.params.id,
  (id) => {
    if (typeof id === 'string') void load(id)
  },
  { immediate: true },
)

// Totals: asked from the server a moment after the last change, newest answer wins.
function schedulePreview(): void {
  if (!isDraft.value) return
  clearTimeout(previewTimer)
  previewTimer = setTimeout(() => {
    const current = ++previewNumber
    previewInvoice(draft())
      .then((result) => {
        if (current === previewNumber) preview.value = result
      })
      .catch(() => {
        if (current === previewNumber) preview.value = null
      })
  }, PREVIEW_DELAY_MS)
}

watch([form, lines], schedulePreview, { deep: true })
onBeforeUnmount(() => {
  clearTimeout(previewTimer)
  clearTimeout(searchTimer)
})

const totals = computed(() => (isDraft.value ? preview.value : invoice.value))

// Customer search (only with the right klanten; without it the fields are typed by hand).
const canSearchCustomers = computed(() => can('klanten'))
const customerSearch = ref('')
const customerResults = ref<Customer[]>([])
let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(customerSearch, (text) => {
  clearTimeout(searchTimer)
  if (text.trim().length < 2) {
    customerResults.value = []
    return
  }
  searchTimer = setTimeout(() => {
    fetchCustomers({ search: text, perPage: 8 })
      .then((page) => {
        customerResults.value = page.data
      })
      .catch(() => {
        customerResults.value = []
      })
  }, 300)
})

async function pickCustomer(customer: Customer): Promise<void> {
  customerSearch.value = ''
  customerResults.value = []
  await acting.run(async () => {
    const profile = await fetchCustomerProfile(customer.id)
    form.customer_id = profile.id
    form.name = profile.customer.name ?? ''
    form.contact = profile.customer.contact ?? ''
    form.address = profile.customer.address ?? ''
    form.email = profile.customer.email ?? ''
    form.vat_number = profile.customer.vat_number ?? ''
    setPaymentDays(profile.payment_days === null ? '' : String(profile.payment_days))
    form.language = profile.language === 'en' ? 'en' : 'nl'
    reverseChargeAllowed.value = profile.reverse_charge_allowed
    if (!profile.reverse_charge_allowed) form.vat_reverse_charge = false
  })
}

function clearCustomer(): void {
  form.customer_id = null
  reverseChargeAllowed.value = false
  form.vat_reverse_charge = false
}

// Article search: a hit becomes a new line with code, name, unit and sale price.
const articleSearch = ref('')
const articleResults = ref<InvoiceArticleHit[]>([])
let articleTimer: ReturnType<typeof setTimeout> | undefined

watch(articleSearch, (text) => {
  clearTimeout(articleTimer)
  if (text.trim().length < 2) {
    articleResults.value = []
    return
  }
  articleTimer = setTimeout(() => {
    searchInvoiceArticles(text.trim())
      .then((hits) => {
        articleResults.value = hits
      })
      .catch(() => {
        articleResults.value = []
      })
  }, 300)
})
onBeforeUnmount(() => {
  clearTimeout(articleTimer)
})

function pickArticle(hit: InvoiceArticleHit): void {
  const line = blankLine()
  line.article_id = hit.id
  line.code = hit.code ?? ''
  line.description = hit.name
  line.unit = hit.unit ?? ''
  line.price = centsToInput(hit.unit_price_cents)
  line.vat_rate = String(hit.vat_rate)
  const empty = lines.value.length === 1 && lines.value[0]?.description === '' && lines.value[0].price === ''
  lines.value = empty ? [line] : [...lines.value, line]
  articleSearch.value = ''
  articleResults.value = []
}

/** The amount of a line as the server calculated it while typing; empty lines have none. */
function amountOf(line: LineForm): number | null {
  const filled = lines.value.filter((candidate) => candidate.description.trim() !== '')
  const index = filled.indexOf(line)
  return index < 0 ? null : (preview.value?.lines?.[index] ?? null)
}

function addLine(): void {
  lines.value.push(blankLine())
}

function removeLine(key: number): void {
  lines.value = lines.value.filter((line) => line.key !== key)
}

async function save(): Promise<Invoice | null> {
  const holder: { saved: Invoice | null } = { saved: null }
  const ok = await saving.run(async () => {
    holder.saved = isNew.value ? await createInvoice(draft()) : await updateInvoice(String(route.params.id), draft())
  })
  const result = holder.saved
  if (!ok || result === null) return null
  invoice.value = result
  if (isNew.value) await router.replace({ name: 'invoice', params: { id: result.id } })
  else fill(result)
  notice.value = 'Opgeslagen.'
  return result
}

async function finalize(): Promise<void> {
  const saved = await save()
  if (saved === null) return
  const ok = await acting.run(async () => {
    invoice.value = await finalizeInvoice(saved.id)
  })
  if (ok && invoice.value !== null) {
    fill(invoice.value)
    notice.value = `Factuur ${invoice.value.number ?? ''} is definitief.`
  }
}

const confirmDelete = ref(false)

async function remove(): Promise<void> {
  const current = invoice.value
  if (current === null) return
  const ok = await acting.run(() => deleteInvoice(current.id))
  confirmDelete.value = false
  if (ok) await router.push({ name: 'invoices' })
}

async function pdf(): Promise<void> {
  const current = invoice.value
  if (current === null) return
  await acting.run(async () => {
    saveFile(await downloadInvoicePdf(current.id))
  })
}

async function credit(): Promise<void> {
  const current = invoice.value
  if (current === null) return
  const holder: { made: Invoice | null } = { made: null }
  const ok = await acting.run(async () => {
    holder.made = await creditInvoice(current.id)
  })
  if (ok && holder.made !== null) await router.push({ name: 'invoice', params: { id: holder.made.id } })
}

const paidDate = ref(today())

async function markPaid(paid: boolean): Promise<void> {
  const current = invoice.value
  if (current === null) return
  const ok = await acting.run(async () => {
    invoice.value = await setInvoicePaid(current.id, paid, paid ? paidDate.value : null, !paid && current.paid_via !== null && current.paid_via !== 'handmatig')
  })
  if (ok) notice.value = paid ? 'Gemarkeerd als betaald.' : 'Staat weer open.'
}

// Mail
const mailOpen = ref(false)
const mail = reactive({ to: '', subject: '', text: '' })

async function openMail(): Promise<void> {
  const current = invoice.value
  if (current === null) return
  const ok = await acting.run(async () => {
    const prefill = await fetchMailDraft(current.id)
    mail.to = prefill.to ?? ''
    mail.subject = prefill.subject
    mail.text = prefill.text
  })
  if (ok) mailOpen.value = true
}

async function send(): Promise<void> {
  const current = invoice.value
  if (current === null) return
  const ok = await acting.run(async () => {
    invoice.value = await sendInvoice(current.id, { to: mail.to, subject: mail.subject, text: mail.text })
  })
  if (ok) {
    mailOpen.value = false
    notice.value = `Factuur wordt verstuurd naar ${mail.to}.`
  }
}

function lineError(index: number, field: string): string | undefined {
  return saving.fieldError(`lines.${String(index)}.${field}`)
}
</script>

<template>
  <UiPageHeader :title="title">
    <template #actions>
      <template v-if="isDraft">
        <UiButton
          v-if="!isNew"
          variant="danger"
          @click="confirmDelete = true"
        >
          Weggooien
        </UiButton>
        <UiButton
          v-if="!isNew"
          :busy="acting.busy.value"
          @click="pdf"
        >
          Voorbeeld-PDF
        </UiButton>
        <UiButton
          :busy="saving.busy.value"
          @click="save"
        >
          Opslaan
        </UiButton>
        <UiButton
          variant="primary"
          :busy="saving.busy.value || acting.busy.value"
          @click="finalize"
        >
          Definitief maken
        </UiButton>
      </template>
      <template v-else-if="invoice">
    <UiButton
              :busy="acting.busy.value"
              @click="pdf"
            >
              PDF
            </UiButton>
            <UiButton
              :busy="acting.busy.value"
              @click="openMail"
            >
              {{ invoice.sent_to ? 'Opnieuw versturen' : 'Versturen' }}
            </UiButton>
            <UiButton
              v-if="invoice.kind === 'factuur' && invoice.status === 'definitief'"
              :busy="acting.busy.value"
              @click="markPaid(true)"
            >
              Betaald
            </UiButton>
            <UiButton
              v-else-if="invoice.kind === 'factuur'"
              :busy="acting.busy.value"
              @click="markPaid(false)"
            >
              Weer openzetten
            </UiButton>
            <UiButton
              v-if="invoice.kind === 'factuur' && invoice.credited_at === null"
              :busy="acting.busy.value"
              @click="credit"
            >
              Creditfactuur
            </UiButton>
      </template>
    </template>
  </UiPageHeader>

  <DocumentChain
    v-if="invoice && !isNew"
    :id="invoice.id"
    kind="invoice"
  />

  <div class="iv-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De factuur kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>

    <p
      v-if="loading"
      class="iv-sub"
    >
      Factuur laden…
    </p>

    <!-- Draft: the form -->
    <template v-else-if="isDraft && !loadError">
      <div class="iv-two">
      <UiCard title="Klant">
        <div
          v-if="canSearchCustomers"
          class="iv-stack"
        >
          <UiField
            v-slot="{ id, describedBy }"
            label="Klant zoeken"
            hint="Kies een klant om naam, adres, betaaltermijn en btw-nummer over te nemen."
          >
            <UiInput
              :id="id"
              v-model="customerSearch"
              type="search"
              :described-by="describedBy"
              placeholder="Naam, e-mail of plaats"
              autocomplete="off"
            />
          </UiField>
          <ul
            v-if="customerResults.length > 0"
            class="iv-results"
          >
            <li
              v-for="customer in customerResults"
              :key="customer.id"
            >
              <UiButton
                variant="ghost"
                @click="pickCustomer(customer)"
              >
                {{ customer.company_name ?? customer.name }}{{ customer.email ? ` · ${customer.email}` : '' }}
              </UiButton>
            </li>
          </ul>
          <p
            v-if="form.customer_id"
            class="iv-sub"
          >
            Gekoppeld aan een klant.
            <UiButton
              variant="ghost"
              @click="clearCustomer"
            >
              Ontkoppelen
            </UiButton>
          </p>
        </div>
        <UiFormGrid :columns="2">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Naam op de factuur"
            required
            :error="saving.fieldError('customer.name')"
          >
            <UiInput
              :id="id"
              v-model="form.name"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Ter attentie van"
          >
            <UiInput
              :id="id"
              v-model="form.contact"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Adres"
          >
            <UiTextarea
              :id="id"
              v-model="form.address"
              :described-by="describedBy"
              :rows="3"
            />
          </UiField>
          <div class="iv-stack">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="E-mail"
              :error="saving.fieldError('customer.email')"
            >
              <UiInput
                :id="id"
                v-model="form.email"
                type="email"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Btw-nummer klant"
            >
              <UiInput
                :id="id"
                v-model="form.vat_number"
                :described-by="describedBy"
                :disabled="form.customer_id !== null"
              />
            </UiField>
          </div>
        </UiFormGrid>
      </UiCard>

      <UiCard title="Factuur">
        <UiFormGrid :columns="2">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Factuurdatum"
            :error="saving.fieldError('invoice_date')"
          >
            <UiInput
              :id="id"
              :model-value="form.invoice_date"
              type="date"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="setInvoiceDate"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Betaaltermijn (dagen)"
            hint="Leeg = standaard"
            :error="saving.fieldError('payment_days')"
          >
            <UiInput
              :id="id"
              :model-value="form.payment_days"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
              @update:model-value="setPaymentDays"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Vervaldatum"
            hint="Leeg = factuurdatum + betaaltermijn"
            :error="saving.fieldError('due_date')"
          >
            <UiInput
              :id="id"
              v-model="form.due_date"
              type="date"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Betreft"
          >
            <UiInput
              :id="id"
              v-model="form.reference"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Taal"
          >
            <UiSelect
              :id="id"
              v-model="form.language"
              :described-by="describedBy"
              :options="languageOptions"
            />
          </UiField>
        </UiFormGrid>
        <label class="iv-check">
          <input
            v-model="form.prices_incl"
            type="checkbox"
          >
          Prijzen zijn inclusief btw
        </label>
        <label
          v-if="reverseChargeAllowed"
          class="iv-check"
        >
          <input
            v-model="form.vat_reverse_charge"
            type="checkbox"
          >
          Btw verlegd (klant met goedgekeurd buitenlands btw-nummer)
        </label>
        <UiFormGrid :columns="2">
          <UiField
            v-slot="{ id, describedBy }"
            label="Tekst boven de regels"
          >
            <UiTextarea
              :id="id"
              v-model="form.intro"
              :described-by="describedBy"
              :rows="2"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Opmerking onder de regels"
          >
            <UiTextarea
              :id="id"
              v-model="form.notes"
              :described-by="describedBy"
              :rows="2"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>
      </div>

      <UiCard title="Regels">
        <UiAlert
          v-if="saving.fieldError('lines')"
          tone="error"
        >
          {{ saving.fieldError('lines') }}
        </UiAlert>
        <div class="iv-article">
          <UiField
            v-slot="{ id, describedBy }"
            label="Artikel zoeken"
            hint="Een artikel wordt een nieuwe regel."
          >
            <UiInput
              :id="id"
              v-model="articleSearch"
              type="search"
              :described-by="describedBy"
              placeholder="Code of naam"
              autocomplete="off"
            />
          </UiField>
          <ul
            v-if="articleResults.length > 0"
            class="iv-results"
          >
            <li
              v-for="hit in articleResults"
              :key="hit.id"
            >
              <UiButton
                variant="ghost"
                @click="pickArticle(hit)"
              >
                {{ hit.code ? `${hit.code} · ` : '' }}{{ hit.name }} · {{ formatCents(hit.unit_price_cents) }}
              </UiButton>
            </li>
          </ul>
        </div>
        <div class="iv-lines">
          <div
            v-for="(line, index) in lines"
            :key="line.key"
            class="iv-line"
          >
            <UiField
              v-slot="{ id, describedBy }"
              label="Code"
              :error="lineError(index, 'code')"
            >
              <UiInput
                :id="id"
                v-model="line.code"
                :described-by="describedBy"
                :maxlength="40"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              class="iv-line-description"
              label="Omschrijving"
              :error="lineError(index, 'description')"
            >
              <UiInput
                :id="id"
                v-model="line.description"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Aantal"
              :error="lineError(index, 'quantity')"
            >
              <UiInput
                :id="id"
                v-model="line.quantity"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Eenh."
              :error="lineError(index, 'unit')"
            >
              <UiInput
                :id="id"
                v-model="line.unit"
                :described-by="describedBy"
                :maxlength="12"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              :label="form.prices_incl ? 'Prijs incl.' : 'Prijs excl.'"
              :error="lineError(index, 'unit_price_cents')"
            >
              <UiInput
                :id="id"
                v-model="line.price"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Btw"
            >
              <UiSelect
                :id="id"
                v-model="line.vat_rate"
                :described-by="describedBy"
                :options="vatOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Omzetgroep"
            >
              <UiSelect
                :id="id"
                v-model="line.revenue_group"
                :described-by="describedBy"
                :options="groupOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id }"
              label="Totaal"
            >
              <output
                :id="id"
                class="iv-line-total"
              >{{ amountOf(line) === null ? '' : formatCents(amountOf(line)) }}</output>
            </UiField>
            <UiButton
              class="iv-line-remove"
              variant="ghost"
              aria-label="Regel verwijderen"
              @click="removeLine(line.key)"
            >
              ×
            </UiButton>
          </div>
        </div>
        <div class="iv-actions">
          <UiButton @click="addLine">
            Regel toevoegen
          </UiButton>
        </div>
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy }"
            label="Korting"
          >
            <UiSelect
              :id="id"
              v-model="form.discount_type"
              :described-by="describedBy"
              :options="discountOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            :label="form.discount_type === 'amount' ? 'Kortingsbedrag' : 'Kortingspercentage'"
          >
            <UiInput
              :id="id"
              v-model="form.discount_value"
              inputmode="decimal"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Kortingstekst"
          >
            <UiInput
              :id="id"
              v-model="form.discount_note"
              :described-by="describedBy"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>
    </template>

    <!-- Final: read-only -->
    <template v-else-if="invoice">
      <div class="iv-meta">
        <UiPill :tone="statusTone(invoice)">
          {{ invoice.overdue ? 'Te laat' : invoice.status_label }}
        </UiPill>
        <p class="iv-sub">
        Datum {{ invoiceDate(invoice.invoice_date) }} · vervalt {{ invoiceDate(invoice.due_date) }}<template v-if="invoice.sent_to"> · verstuurd naar {{ invoice.sent_to }}</template><template v-if="invoice.credit_of_number"> · creditering van {{ invoice.credit_of_number }}</template>
      </p>
      </div>
      <p
        v-for="creditNote in invoice.credits"
        :key="creditNote.id"
        class="iv-sub"
      >
        <RouterLink :to="{ name: 'invoice', params: { id: creditNote.id } }">
          Creditfactuur {{ creditNote.number ?? '(concept)' }}
        </RouterLink>
      </p>
      <div class="iv-cards">
        <UiCard title="Klant">
          <p class="iv-strong">
            {{ invoice.customer_name }}
          </p>
          <p class="iv-pre">
            {{ invoice.customer.address }}
          </p>
          <p class="iv-sub">
            {{ invoice.customer.email }}
          </p>
        </UiCard>
        <UiCard
          v-if="invoice.kind === 'factuur'"
          title="Betaling"
        >
          <template v-if="invoice.status === 'definitief'">
            <p class="iv-sub">
              Openstaand, vervalt {{ invoiceDate(invoice.due_date) }}.
            </p>
            <UiField
              v-slot="{ id, describedBy }"
              label="Betaald op"
              hint="Datum die de knop Betaald bovenaan vastlegt."
            >
              <UiInput
                :id="id"
                v-model="paidDate"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
          </template>
          <template v-else>
            <p class="iv-sub">
              Betaald{{ invoice.paid_via && invoice.paid_via !== 'handmatig' ? ` (${invoice.paid_via})` : '' }}.
            </p>
          </template>
          <p
            v-for="payment in invoice.online_payments ?? []"
            :key="payment.id"
            class="iv-sub"
          >
            Online betaling {{ formatCents(payment.amount_cents) }}: {{ payment.status }}{{ payment.method ? ` (${payment.method})` : '' }},
            {{ momentDate(payment.paid_at ?? payment.created_at) }}
          </p>
          <template v-if="(invoice.reminders ?? []).length > 0">
            <p class="iv-sub">
              Herinneringen:
            </p>
            <p
              v-for="reminder in invoice.reminders ?? []"
              :key="reminder.step_key"
              class="iv-sub"
            >
              {{ reminder.title }} {{ reminder.status }} op {{ momentDate(reminder.sent_at) }}{{ reminder.sent_to ? ` aan ${reminder.sent_to}` : '' }}{{ reminder.reason ? `: ${reminder.reason}` : '' }}
            </p>
          </template>
        </UiCard>
      </div>

      <UiCard title="Regels">
        <UiTable
          :columns="lineColumns"
          :rows="invoice.lines"
          :row-key="(line) => line.id"
          caption="Factuurregels"
          empty="Geen regels."
        >
          <template #cell-code="{ row }">
            <span class="iv-sub">{{ row.code ?? '' }}</span>
          </template>
          <template #cell-description="{ row }">
            <span class="iv-name">{{ row.description }}</span>
          </template>
          <template #cell-quantity="{ row }">
            {{ row.quantity.replace('.', ',') }}
          </template>
          <template #cell-unit="{ row }">
            {{ row.unit ?? '' }}
          </template>
          <template #cell-group="{ row }">
            {{ row.revenue_group_label }}
          </template>
          <template #cell-price="{ row }">
            {{ formatCents(row.unit_price_cents) }}
          </template>
          <template #cell-vat="{ row }">
            {{ row.vat_rate }}%
          </template>
          <template #cell-amount="{ row }">
            {{ formatCents(row.amount_cents) }}
          </template>
        </UiTable>
      </UiCard>
    </template>

    <UiCard
      v-if="totals"
      title="Totaal"
      :class="{ 'iv-totals-card': !isDraft }"
    >
      <div
        v-if="(totals.categories ?? []).length > 1"
        class="iv-categories"
      >
        <p class="iv-sub">
          Omzet per categorie (voor de boekhouding)
        </p>
        <dl class="iv-totals">
          <template
            v-for="row in totals.categories ?? []"
            :key="`${row.group}-${String(row.rate)}`"
          >
            <dt>{{ GROUP_LABELS[row.group as RevenueGroup] ?? row.group }} ({{ row.rate }}%)</dt>
            <dd>{{ formatCents(row.excl_cents) }}</dd>
          </template>
        </dl>
      </div>
      <dl class="iv-totals">
        <template v-if="totals.discount_total_cents !== 0">
          <dt>Subtotaal</dt>
          <dd>{{ formatCents(totals.subtotal_cents) }}</dd>
          <dt>Korting</dt>
          <dd>− {{ formatCents(totals.discount_total_cents) }}</dd>
        </template>
        <dt>Totaal excl. btw</dt>
        <dd>{{ formatCents(totals.excl_cents) }}</dd>
        <template
          v-for="row in totals.vat"
          :key="row.rate"
        >
          <dt>Btw {{ row.rate }}% over {{ formatCents(row.excl_cents) }}</dt>
          <dd>{{ formatCents(row.vat_cents) }}</dd>
        </template>
        <dt class="iv-strong">
          Totaal
        </dt>
        <dd class="iv-strong">
          {{ formatCents(totals.total_cents) }}
        </dd>
      </dl>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="confirmDelete"
    title="Concept weggooien?"
  >
    <p>Dit concept verdwijnt. Een concept heeft nog geen nummer, dus er ontstaat geen gat in de nummering.</p>
    <template #actions>
      <UiButton @click="confirmDelete = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="remove"
      >
        Weggooien
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="mailOpen"
    title="Factuur mailen"
  >
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Aan"
        :error="acting.fieldError('to')"
      >
        <UiInput
          :id="id"
          v-model="mail.to"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Onderwerp"
        :error="acting.fieldError('subject')"
      >
        <UiInput
          :id="id"
          v-model="mail.subject"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Tekst"
        class="full"
      >
        <UiTextarea
          :id="id"
          v-model="mail.text"
          :described-by="describedBy"
          :rows="8"
        />
      </UiField>
    </UiFormGrid>
    <template #actions>
      <UiButton @click="mailOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="acting.busy.value"
        @click="send"
      >
        Versturen
      </UiButton>
    </template>
  </UiDialog>
</template>
