<script setup lang="ts">
import { defineAsyncComponent, computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { backToList } from '@/composables/listReturn'
import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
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
  invoiceDate,
  previewInvoice,
  saveFile,
  saveFollowUp,
  sendInvoice,
  setInvoicePaid,
  today,
  updateInvoice,
  type Draft,
  type Invoice,
  type InvoicePreview,
} from '@/api/invoices'
import { type Customer } from '@/api/klanten'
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
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can } from '@/session'
import { centsToInput, inputToCents } from '@/utils/money'

import InvoiceCustomerCard from './InvoiceCustomerCard.vue'
import InvoiceFinalBlock from './InvoiceFinalBlock.vue'
import { blankLine, filled, newLineKey, type InvoiceForm, type LineForm } from './invoice-form'
import InvoiceLinesCard from './InvoiceLinesCard.vue'
import InvoiceMailDialog from './InvoiceMailDialog.vue'
import InvoiceTotalsCard from './InvoiceTotalsCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { inputToBp, inputToHundredths, inputToInt, UNREADABLE_NUMBER } from '@/utils/number-input'
import { inputToQuantity } from '@/utils/quantity'

import './invoices.css'

/**
 * One invoice (ADR 0050). A draft is a form: customer, dates, lines and discount; the totals come from the server
 * (`/preview`, ADR 0016). A final invoice is read-only with its actions: PDF, mail, paid or open, credit.
 */

/** Wait after the last change before asking the server for the totals. */
const PREVIEW_DELAY_MS = 400

const route = useRoute()
const router = useRouter()

const invoice = ref<Invoice | null>(null)
useRecordLabel(() => invoice.value?.number ?? 'Concept')
const loading = ref(true)
const loadError = ref<string | null>(null)
const preview = ref<InvoicePreview | null>(null)
const notice = ref<string | null>(null)
/** What the server warned about when this draft was made from a work order (passed along by that screen). */
const warnings = ref<string[]>([])

const form: InvoiceForm = reactive({
  customer_id: null,
  name: '',
  contact: '',
  address: '',
  email: '',
  phone: '',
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
const reverseChargeAllowed = ref(false)
const guard = provideUnsavedGuard()
const typed = useDirtyBlock('Factuur', () => [form, lines.value])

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

const languageOptions = [{ value: 'nl', label: 'Nederlands' }, { value: 'en', label: 'Engels' }]

/** Fills the form from an invoice of the server. */
function fill(source: Invoice): void {
  const draft = draftOf(source)
  form.customer_id = draft.customer_id ?? null
  form.name = draft.customer.name ?? ''
  form.contact = draft.customer.contact ?? ''
  form.address = draft.customer.address ?? ''
  form.email = draft.customer.email ?? ''
  form.phone = draft.customer.phone ?? ''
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
  reverseChargeAllowed.value = form.vat_reverse_charge || source.reverse_charge_allowed === true
  lines.value = draft.lines.map((line) => ({
    key: newLineKey(),
    article_id: line.article_id ?? null,
    code: line.code ?? '',
    description: line.description,
    quantity: line.quantity.replace('.', ','),
    price: centsToInput(line.unit_price_cents),
    unit: line.unit ?? '',
    vat_rate: String(line.vat_rate),
    revenue_group: line.revenue_group ?? 'producten',
    is_deposit: line.is_deposit ?? false,
  }))
  typed.markClean()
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

/** The discount in cents or basis points; undefined when the text cannot be read. */
function discountValue(): number | null | undefined {
  return form.discount_type === 'amount' ? inputToCents(form.discount_value) : inputToBp(form.discount_value)
}

/** A message per field with a number that cannot be read, as `lines.<row>.<field>`; nothing is saved while there is one. */
const unreadable = computed(() => {
  const problems: Record<string, string> = {}
  if (inputToInt(form.payment_days) === undefined) problems.payment_days = UNREADABLE_NUMBER
  if (discountValue() === undefined) problems.discount_value = UNREADABLE_NUMBER
  lines.value.forEach((line, index) => {
    if (!filled(line)) return
    if (inputToQuantity(line.quantity, true) === undefined) problems[`lines.${String(index)}.quantity`] = UNREADABLE_NUMBER
    if (inputToHundredths(line.price) === undefined) problems[`lines.${String(index)}.unit_price_cents`] = UNREADABLE_NUMBER
  })
  return problems
})

/** The form as a draft for the API; prices and discount as whole cents or basis points. */
function draft(): Draft {
  const discount = discountValue() ?? 0
  return {
    customer_id: form.customer_id,
    invoice_date: form.invoice_date || null,
    due_date: form.due_date || null,
    payment_days: inputToInt(form.payment_days) ?? null,
    language: form.language === 'en' ? 'en' : 'nl',
    reference: form.reference || null,
    customer: { name: form.name, contact: form.contact || null, address: form.address || null, email: form.email || null, phone: form.phone || null, vat_number: form.vat_number || null },
    intro: form.intro || null,
    notes: form.notes || null,
    prices_incl: form.prices_incl,
    vat_reverse_charge: form.vat_reverse_charge,
    discount_type: form.discount_type === 'amount' ? 'amount' : 'pct',
    discount_bp: form.discount_type === 'amount' ? 0 : discount,
    discount_cents: form.discount_type === 'amount' ? discount : 0,
    discount_note: form.discount_note || null,
    lines: lines.value
      .filter(filled)
      .map((line) => ({
        article_id: line.article_id,
        code: line.code || null,
        description: line.description,
        quantity: inputToQuantity(line.quantity, true) ?? '0',
        unit: line.unit || null,
        unit_price_cents: inputToHundredths(line.price) ?? 0,
        vat_rate: Number(line.vat_rate),
        revenue_group: line.revenue_group,
        is_deposit: line.is_deposit,
      })),
  }
}

// Declared before the immediate route watch below: load('nieuw') schedules a preview while the setup still runs.
let previewTimer: ReturnType<typeof setTimeout> | undefined
let previewNumber = 0

const leaveSignal = useLeaveSignal()

async function load(id: string): Promise<void> {
  notice.value = null
  const passed: unknown = (window.history.state as { warnings?: unknown } | null)?.warnings
  warnings.value = Array.isArray(passed) ? passed.filter((text) => typeof text === 'string') : []
  if (id === 'nieuw') {
    invoice.value = null
    lines.value = [blankLine()]
    typed.markClean()
    loading.value = false
    schedulePreview()
    return
  }
  loading.value = true
  try {
    invoice.value = await fetchInvoice(id, undefined, leaveSignal)
    fill(invoice.value)
    loadError.value = null
  } catch (error) {
    if (isAbortError(error)) return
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
    const asked = draft()
    // A line whose description is still to be typed counts already.
    previewInvoice({ ...asked, lines: asked.lines.map((line) => ({ ...line, description: line.description.trim() === '' ? '-' : line.description })) })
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
})

const totals = computed(() => (isDraft.value ? preview.value : invoice.value))

// Customer: the card searches, the picked customer is loaded here.
const canSearchCustomers = computed(() => can('klanten.inzien'))

async function pickCustomer(customer: Customer): Promise<void> {
  await acting.run(async () => {
    const profile = await fetchCustomerProfile(customer.id)
    form.customer_id = profile.id
    form.name = profile.customer.name ?? ''
    form.contact = profile.customer.contact ?? ''
    form.address = profile.customer.address ?? ''
    form.email = profile.customer.email ?? ''
    form.phone = profile.customer.phone ?? ''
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

/** The keys of the lines of the last save, in the order the server saw them. */
let sentKeys: number[] = []

/** The message for a field; the server counts only the lines that were sent, the screen has the empty rows as well. */
function lineFieldError(field: string): string | undefined {
  const own = unreadable.value[field]
  const place = /^lines\.(\d+)\.(.+)$/.exec(field)
  if (own !== undefined || place === null) return own ?? saving.fieldError(field)
  const sent = sentKeys.indexOf(lines.value[Number(place[1])]?.key ?? 0)
  return sent < 0 ? undefined : saving.fieldError(`lines.${String(sent)}.${String(place[2])}`)
}

/** Somebody else changed this draft after it was opened here; only opening it again helps. */
const changedElsewhere = ref(false)

async function reload(): Promise<void> {
  saving.error.value = null
  changedElsewhere.value = false
  await load(String(route.params.id))
}

async function save(): Promise<Invoice | null> {
  sentKeys = []
  changedElsewhere.value = false
  if (saving.refuse(unreadable.value)) return null
  sentKeys = lines.value.filter(filled).map((line) => line.key)
  const holder: { saved: Invoice | null } = { saved: null }
  const ok = await saving.run(async () => {
    try {
      holder.saved = isNew.value ? await createInvoice(draft()) : await updateInvoice(String(route.params.id), draft(), invoice.value?.version)
    } catch (error) {
      changedElsewhere.value = error instanceof ApiError && error.code === 'changed_elsewhere'
      throw error
    }
  })
  const result = holder.saved
  if (!ok || result === null) return null
  invoice.value = result
  typed.markClean()
  if (isNew.value) await router.replace({ name: 'invoice', params: { id: result.id } })
  else fill(result)
  notice.value = 'Opgeslagen.'
  return result
}

/** Asks first when the draft has another date than today: numbers and dates of final invoices belong in the same order. */
const confirmDate = ref(false)

async function askFinalize(): Promise<void> {
  if (form.invoice_date !== today()) confirmDate.value = true
  else await finalize()
}

async function finalizeWith(date: string): Promise<void> {
  confirmDate.value = false
  if (date !== form.invoice_date) setInvoiceDate(date)
  await finalize()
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
  if (!ok) return
  typed.markClean()
  await router.push(backToList('invoices'))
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

/** Asks first when the customer paid online: open again means that reminders go out and the customer can pay twice. */
const confirmReopen = ref(false)

async function reopen(): Promise<void> {
  const via = invoice.value?.paid_via ?? null
  if (via !== null && via !== 'handmatig') confirmReopen.value = true
  else await markPaid(false)
}

async function markPaid(paid: boolean, confirmed = false): Promise<void> {
  const current = invoice.value
  if (current === null) return
  const ok = await acting.run(async () => {
    invoice.value = await setInvoicePaid(current.id, paid, paid ? paidDate.value : null, confirmed)
  })
  confirmReopen.value = false
  if (ok) notice.value = paid ? 'Gemarkeerd als betaald.' : 'Staat weer open.'
}

/** Given on paper, or no reminder before a date (Melding: TAK-0540). */
async function followUp(changes: Parameters<typeof saveFollowUp>[1]): Promise<void> {
  const current = invoice.value
  if (current === null) return
  const ok = await acting.run(async () => {
    invoice.value = await saveFollowUp(current.id, changes)
  })
  if (ok) notice.value = 'Vastgelegd.'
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
</script>

<template>
  <UiPageHeader :title="title">
    <template #actions>
      <template v-if="isDraft">
        <UiButton
          v-if="!isNew && can('facturen.volledig')"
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
          v-if="can('facturen.bewerken')"
          :busy="saving.busy.value"
          @click="save"
        >
          Opslaan
        </UiButton>
        <UiButton
          v-if="can('facturen.bewerken')"
          variant="primary"
          :busy="saving.busy.value || acting.busy.value"
          @click="askFinalize"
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
              v-if="can('facturen.bewerken')"
              :busy="acting.busy.value"
              @click="openMail"
            >
              {{ invoice.sent_to ? 'Opnieuw versturen' : 'Versturen' }}
            </UiButton>
            <UiButton
              v-if="invoice.kind === 'factuur' && invoice.status === 'definitief' && can('facturen.bewerken')"
              :busy="acting.busy.value"
              @click="markPaid(true)"
            >
              Betaald
            </UiButton>
            <UiButton
              v-else-if="invoice.kind === 'factuur' && can('facturen.bewerken')"
              :busy="acting.busy.value"
              @click="reopen"
            >
              Weer openzetten
            </UiButton>
            <UiButton
              v-if="invoice.kind === 'factuur' && invoice.credited_at === null && can('facturen.crediteren')"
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
      <UiButton
        v-if="changedElsewhere"
        @click="reload"
      >
        Opnieuw laden
      </UiButton>
    </UiAlert>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <UiAlert
      v-for="warning in isDraft ? warnings : []"
      :key="warning"
      tone="warning"
    >
      {{ warning }}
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
      <UiEditArea right="facturen.bewerken" note>
        <div class="iv-two">
          <InvoiceCustomerCard
            v-model:form="form"
            :can-search="canSearchCustomers"
            :field-error="saving.fieldError"
            @pick="pickCustomer"
            @clear="clearCustomer"
          />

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
      </UiEditArea>

      <UiEditArea right="facturen.bewerken">
        <InvoiceLinesCard
          v-model:lines="lines"
          v-model:form="form"
          :amounts="preview?.lines"
          :field-error="lineFieldError"
        />
      </UiEditArea>
    </template>

    <!-- Final: read-only -->
    <InvoiceFinalBlock
      v-else-if="invoice"
      v-model:paid-date="paidDate"
      :invoice="invoice"
      :busy="acting.busy.value"
      @follow-up="followUp"
    />

    <InvoiceTotalsCard
      v-if="totals"
      :totals="totals"
      :is-draft="isDraft"
    />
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
    v-model:open="confirmDate"
    title="Factuurdatum op vandaag zetten?"
  >
    <p>De factuurdatum van dit concept is {{ form.invoice_date === '' ? 'leeg' : invoiceDate(form.invoice_date) }}. Met de datum van vandaag telt de betaaltermijn vanaf nu.</p>
    <template #actions>
      <UiButton @click="confirmDate = false">
        Annuleren
      </UiButton>
      <UiButton
        v-if="form.invoice_date !== ''"
        @click="finalizeWith(form.invoice_date)"
      >
        Datum houden
      </UiButton>
      <UiButton
        variant="primary"
        @click="finalizeWith(today())"
      >
        Op vandaag zetten
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="confirmReopen"
    title="Online betaalde factuur weer openzetten?"
  >
    <p>De klant heeft deze factuur online betaald. Zet je hem weer open, dan kan de klant hem opnieuw betalen en krijgt hij weer herinneringen.</p>
    <template #actions>
      <UiButton @click="confirmReopen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="markPaid(false, true)"
      >
        Weer openzetten
      </UiButton>
    </template>
  </UiDialog>

  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />

  <InvoiceMailDialog
    v-model:open="mailOpen"
    v-model:mail="mail"
    :busy="acting.busy.value"
    :errors="{ to: acting.fieldError('to'), subject: acting.fieldError('subject') }"
    @send="send"
  />
</template>
