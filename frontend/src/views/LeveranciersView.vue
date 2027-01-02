<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref, useTemplateRef } from 'vue'

import { fetchDeliveryChoices, type DeliveryLocation } from '@/api/deliveryLocations'
import { ApiError } from '@/api/errors'
import {
  archiveSupplier,
  checkSupplierVat,
  lookupSupplierVat,
  createSupplier,
  deleteSupplier,
  fetchSupplier,
  fetchSuppliers,
  restoreSupplier,
  SUPPLIER_CONTACT_ROLES,
  SUPPLIERS_PER_PAGE,
  suppliersPreload,
  updateSupplier,
  type Supplier,
  type SupplierInput,
  type SupplierStatus,
  type SupplierSummary,
} from '@/api/suppliers'
import SupplierDiscountRules from '@/components/purchasing/SupplierDiscountRules.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { centsToInput, inputToCents } from '@/utils/money'

import { countryOptions } from './supplier-countries'
import { rowKey } from '@/utils/row-key'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import { quantityToInput } from '@/utils/quantity'
import type { SortState } from '@/components/ui/sort'
import { choiceField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

// Loaded on demand so the logbook code stays out of the main bundle's preload list.
const SupplierLogbook = defineAsyncComponent(() => import('@/components/purchasing/SupplierLogbook.vue'))

/**
 * Artikelen > Leveranciers: the suppliers with their contact persons, searched and paged on the server.
 * A supplier that articles use is archived instead of deleted; its price factor stays on the Prijsfactor screen.
 */

const suppliers = ref<SupplierSummary[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const search = ref('')
const status = ref<SupplierStatus>('actief')
const page = ref(1)
const pageSize = ref(SUPPLIERS_PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

const columns = [
  { key: 'name', label: 'Naam' },
  { key: 'contact', label: 'Contactpersoon' },
  { key: 'email', label: 'E-mailadres' },
  { key: 'phone', label: 'Telefoon' },
  { key: 'city', label: 'Plaats' },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const statusOptions = [
  { value: 'actief', label: 'Actieve leveranciers' },
  { value: 'archief', label: 'Gearchiveerd' },
]
const roleOptions = SUPPLIER_CONTACT_ROLES.map((role) => ({ value: role.value, label: role.label }))

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchSuppliers({ search: search.value, status: status.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    suppliers.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

const { filtered } = useListAddress({
  zoek: textField(search),
  status: choiceField(status, statusOptions),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(async () => {
  // The page loaded ahead is the plain first page.
  if (filtered) {
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const firstPage = await suppliersPreload.take()
    if (current !== requestNumber) return
    suppliers.value = firstPage.data
    total.value = firstPage.total
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
})

/** The text fields of the form, in the order the dialog shows them. */
const TEXT_FIELDS = [
  { key: 'name', label: 'Naam', type: 'text', full: true },
  { key: 'code', label: 'Code', type: 'text', full: false },
  { key: 'customer_no', label: 'Ons klantnummer', type: 'text', full: false },
  { key: 'contact_name', label: 'Contactpersoon', type: 'text', full: false },
  { key: 'phone', label: 'Telefoon', type: 'tel', full: false },
  { key: 'email', label: 'E-mailadres', type: 'email', full: false },
  { key: 'order_email', label: 'E-mailadres voor bestellingen', type: 'email', full: false },
  { key: 'website', label: 'Website', type: 'url', full: true },
  { key: 'address', label: 'Adres', type: 'text', full: true },
  { key: 'postal_code', label: 'Postcode', type: 'text', full: false },
  { key: 'city', label: 'Plaats', type: 'text', full: false },
  { key: 'country', label: 'Land', type: 'text', full: false },
  { key: 'vat_no', label: 'Btw-nummer', type: 'text', full: false },
  { key: 'chamber_no', label: 'KvK-nummer', type: 'text', full: false },
  { key: 'iban', label: 'IBAN', type: 'text', full: false },
  { key: 'bank', label: 'Bank', type: 'text', full: false },
  { key: 'bic', label: 'BIC', type: 'text', full: false },
  { key: 'creditor_no', label: 'Crediteurnummer', type: 'text', full: false },
  { key: 'currency', label: 'Valuta', type: 'text', full: false },
  { key: 'pickup_address', label: 'Ophaaladres', type: 'text', full: true },
  { key: 'discount_note', label: 'Notitie over de korting', type: 'text', full: true },
] as const

/** Fields the supplier form cannot be saved without (the server checks the same). */
const REQUIRED_FIELDS: readonly string[] = ['name', 'country', 'currency', 'order_email']

const incotermOptions = [
  { value: '', label: 'Geen' },
  ...['EXW', 'FCA', 'FOB', 'CIF', 'DAP', 'DDP'].map((value) => ({ value, label: value })),
]
const prepaymentOptions = [
  { value: 'nee', label: 'Nee' },
  { value: 'ja', label: 'Ja' },
]

type TextKey = (typeof TEXT_FIELDS)[number]['key']

/** Our own delivery locations (Melding: TAK-0651); with only one there is nothing to choose. */
const locations = ref<DeliveryLocation[]>([])
const locationOptions = computed(() => [{ value: '', label: `Algemene standaard${locations.value[0] ? ` (${locations.value[0].name})` : ''}` }, ...locations.value.map((location) => ({ value: location.id, label: location.name }))])
onMounted(async () => {
  if (can('inkoop.inzien')) locations.value = await fetchDeliveryChoices().catch(() => [])
})

/** The languages of a purchase order (Melding: TAK-0022). */
const languageOptions = [
  { value: '', label: 'Automatisch (Nederlands in Nederland, anders Engels)' },
  { value: 'nl', label: 'Nederlands' },
  { value: 'en', label: 'Engels' },
  { value: 'de', label: 'Duits' },
]

interface ContactRow {
  name: string
  role: string
  email: string
  phone: string
  mobile: string
}

interface SupplierForm {
  text: Record<TextKey, string>
  language: string
  deliveryLocation: string
  paymentDays: string
  minOrder: string
  franco: string
  discount: string
  notes: string
  prepayment: string
  depositPct: string
  productionDays: string
  transportDays: string
  incoterm: string
  contacts: ContactRow[]
}

/** A contact row nothing was typed in; it is left out when saving. */
function isEmptyContact(contact: ContactRow): boolean {
  return [contact.name, contact.email, contact.phone, contact.mobile].every((text) => text.trim() === '')
}

function emptyForm(): SupplierForm {
  const text = Object.fromEntries(TEXT_FIELDS.map((field) => [field.key, ''])) as Record<TextKey, string>
  text.country = 'Nederland'
  text.currency = 'EUR'
  return {
    text, language: '', deliveryLocation: '', paymentDays: '', minOrder: '', franco: '', discount: '', notes: '',
    prepayment: 'nee', depositPct: '', productionDays: '', transportDays: '', incoterm: '', contacts: [],
  }
}

function formOf(supplier: Supplier): SupplierForm {
  const text = Object.fromEntries(TEXT_FIELDS.map((field) => [field.key, supplier[field.key] ?? ''])) as Record<TextKey, string>
  return {
    text,
    language: supplier.language ?? '',
    deliveryLocation: supplier.delivery_location_id ?? '',
    paymentDays: supplier.payment_days === null ? '' : String(supplier.payment_days),
    minOrder: centsToInput(supplier.min_order_amount_cents),
    franco: centsToInput(supplier.franco_amount_cents),
    discount: quantityToInput(supplier.default_discount_pct),
    notes: supplier.notes ?? '',
    prepayment: supplier.prepayment === true ? 'ja' : 'nee',
    depositPct: quantityToInput(supplier.deposit_pct),
    productionDays: supplier.production_days == null ? '' : String(supplier.production_days),
    transportDays: supplier.transport_days == null ? '' : String(supplier.transport_days),
    incoterm: supplier.incoterm ?? '',
    contacts: supplier.contacts.map((contact) => ({ name: contact.name, role: contact.role, email: contact.email ?? '', phone: contact.phone ?? '', mobile: contact.mobile ?? '' })),
  }
}

const dialogOpen = ref(false)
const editing = ref<Supplier | null>(null)
const form = ref<SupplierForm>(emptyForm())
const saving = useSubmit()
const discountRules = useTemplateRef<InstanceType<typeof SupplierDiscountRules>>('discountRules')
const localErrors = ref<Record<string, string>>({})
/** Only an admin may choose or change the supplier code; everyone else gets the next free number (Melding: TAK-0054). */
const canEditCode = computed(() => can('inkoop.volledig'))
/** Set once the admin has seen the warning about a changed code and saves again. */
const codeChangeConfirmed = ref(false)
const confirmDelete = ref(false)
const vatBusy = ref(false)
const vatError = ref<string | null>(null)
/** The outcome of a lookup on a number that is not saved yet (a new supplier or an edited number). */
const lookupNote = ref<string | null>(null)

/** The check that keeps its result works on the saved number; a new supplier or an edited number is only looked up. */
const canCheckVat = computed(() => editing.value !== null && editing.value.vat_no !== null && editing.value.vat_no.trim() !== '' && form.value.text.vat_no.trim() === editing.value.vat_no.trim())

/** The last result of the check as one sentence, with the name VIES knows next to the supplier's own name. */
const vatNote = computed(() => {
  if (lookupNote.value !== null) return lookupNote.value
  const supplier = editing.value
  if (supplier === null || supplier.vat_status === null) return null
  const when = supplier.vat_checked_at === null ? '' : ` (${new Date(supplier.vat_checked_at).toLocaleDateString('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium' })})`
  if (supplier.vat_status === 'geldig') return `VIES${when}: geldig${supplier.vat_name === null ? '' : `, op naam van ${supplier.vat_name}`}. Eigen naam: ${supplier.name}.`
  if (supplier.vat_status === 'ongeldig') return `VIES${when}: dit btw-nummer bestaat niet.`
  return `VIES${when} was niet bereikbaar. Probeer het later opnieuw.`
})

/** Counts the opened forms: a late VIES answer for an earlier form is dropped (Melding: TAK-0532). */
let formNumber = 0

function resetVat(): void {
  formNumber++
  vatBusy.value = false
  vatError.value = null
  lookupNote.value = null
}

async function checkVat(): Promise<void> {
  const current = formNumber
  vatBusy.value = true
  vatError.value = null
  lookupNote.value = null
  try {
    if (editing.value !== null && canCheckVat.value) {
      const { vat_status, vat_checked_at, vat_name } = await checkSupplierVat(editing.value.id)
      if (current === formNumber) editing.value = { ...editing.value, vat_status, vat_checked_at, vat_name }
    } else {
      const result = await lookupSupplierVat(form.value.text.vat_no)
      if (current === formNumber) showLookup(result)
    }
  } catch (error) {
    if (current === formNumber) vatError.value = errorText(error)
  } finally {
    if (current === formNumber) vatBusy.value = false
  }
}

/** Fills an empty name and address with what VIES knows of the typed number; nothing is saved. */
function showLookup(result: Awaited<ReturnType<typeof lookupSupplierVat>>): void {
  if (result.status === 'geldig') {
    if (form.value.text.name.trim() === '' && result.name !== null) form.value.text.name = result.name
    if (form.value.text.address.trim() === '' && result.address !== null) form.value.text.address = result.address
    lookupNote.value = result.name === null ? 'VIES: geldig btw-nummer.' : `VIES: geldig, op naam van ${result.name}. Lege velden zijn aangevuld; controleer het adres.`
  } else if (result.status === 'ongeldig') {
    lookupNote.value = 'VIES: dit btw-nummer bestaat niet.'
  } else {
    lookupNote.value = 'VIES is nu niet bereikbaar. Probeer het later opnieuw.'
  }
}

/** A field error from the server or from reading an amount in the browser. */
function errorOf(field: string): string | undefined {
  return localErrors.value[field] ?? saving.fieldError(field)
}

const fieldKeys = [...TEXT_FIELDS.map((field) => field.key), 'language', 'delivery_location_id', 'payment_days', 'min_order_amount_cents', 'franco_amount_cents', 'default_discount_pct', 'notes', 'prepayment', 'deposit_pct', 'production_days', 'transport_days', 'incoterm']
const generalError = computed(() => {
  const supplierError = saving.fieldError('supplier')
  if (supplierError !== undefined) return supplierError
  return fieldKeys.some((field) => errorOf(field) !== undefined) ? null : saving.error.value
})

function openNew(): void {
  editing.value = null
  codeChangeConfirmed.value = false
  resetVat()
  form.value = emptyForm()
  resetErrors()
  dialogOpen.value = true
}

async function openEdit(summary: SupplierSummary): Promise<void> {
  resetErrors()
  const result: { supplier: Supplier | null } = { supplier: null }
  const ok = await saving.run(async () => {
    result.supplier = await fetchSupplier(summary.id)
  })
  if (!ok || result.supplier === null) {
    loadError.value = saving.error.value
    return
  }
  editing.value = result.supplier
  codeChangeConfirmed.value = false
  resetVat()
  form.value = formOf(result.supplier)
  dialogOpen.value = true
}

function resetErrors(): void {
  saving.error.value = null
  saving.fieldErrors.value = {}
  localErrors.value = {}
  confirmDelete.value = false
}

function emptyToNull(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

/** Builds the request body; amounts that cannot be read stop it with a field error. */
function inputOf(current: SupplierForm): SupplierInput | null {
  const errors: Record<string, string> = {}
  const amount = (text: string, field: string): number | null => {
    const cents = inputToCents(text)
    if (cents === undefined) {
      errors[field] = 'Geen geldig bedrag.'
      return null
    }
    return cents
  }
  const minOrder = amount(current.minOrder, 'min_order_amount_cents')
  const franco = amount(current.franco, 'franco_amount_cents')
  const days = current.paymentDays.trim()
  if (days !== '' && !/^\d+$/.test(days)) errors.payment_days = 'Geef een aantal dagen.'
  const dayCount = (value: string, field: string): number | null => {
    const trimmed = value.trim()
    if (trimmed === '') return null
    if (!/^\d+$/.test(trimmed) || Number(trimmed) > 365) {
      errors[field] = 'Geef een aantal dagen (0 tot 365).'
      return null
    }
    return Number(trimmed)
  }
  const percentage = (text: string, field: string): string | null => {
    const value = readNumber(text)
    if (value === undefined) errors[field] = UNREADABLE_NUMBER
    return value ?? null
  }
  const discount = percentage(current.discount, 'default_discount_pct')
  const deposit = percentage(current.depositPct, 'deposit_pct')
  const productionDays = dayCount(current.productionDays, 'production_days')
  const transportDays = dayCount(current.transportDays, 'transport_days')
  for (const field of TEXT_FIELDS) {
    if (REQUIRED_FIELDS.includes(field.key) && current.text[field.key].trim() === '') errors[field.key] = 'Dit veld is verplicht.'
  }
  current.contacts.forEach((contact, index) => {
    if (contact.name.trim() === '' && !isEmptyContact(contact)) errors[`contacts.${String(index)}.name`] = 'Vul de naam in, of haal deze contactpersoon weg.'
  })
  localErrors.value = errors
  if (Object.keys(errors).length > 0) return null

  const text = Object.fromEntries(TEXT_FIELDS.map((field) => [field.key, emptyToNull(current.text[field.key])])) as Record<TextKey, string | null>
  return {
    ...text,
    name: current.text.name.trim(),
    language: current.language === '' ? null : current.language,
    delivery_location_id: current.deliveryLocation === '' ? null : current.deliveryLocation,
    payment_days: days === '' ? null : Number(days),
    min_order_amount_cents: minOrder,
    franco_amount_cents: franco,
    default_discount_pct: discount,
    notes: emptyToNull(current.notes),
    prepayment: current.prepayment === 'ja',
    deposit_pct: deposit,
    production_days: productionDays,
    transport_days: transportDays,
    incoterm: current.incoterm === '' ? null : current.incoterm,
    contacts: current.contacts
      .filter((contact) => !isEmptyContact(contact))
      .map((contact) => ({ name: contact.name.trim(), role: contact.role, email: emptyToNull(contact.email), phone: emptyToNull(contact.phone), mobile: emptyToNull(contact.mobile) })),
  }
}

async function submit(): Promise<void> {
  saving.error.value = null
  saving.fieldErrors.value = {}
  const input = inputOf(form.value)
  if (input === null) return
  const current = editing.value
  // A changed code can break references: warn once, the second click on Opslaan goes through.
  if (current !== null && canEditCode.value && !codeChangeConfirmed.value && form.value.text.code.trim() !== '' && form.value.text.code.trim() !== (current.code ?? '')) {
    localErrors.value = { code: 'Een ander nummer van de leverancier kan verwijzingen breken. Klik nogmaals op Opslaan om te bevestigen.' }
    codeChangeConfirmed.value = true
    return
  }
  // Typed discounts below the form go along; when they are refused the dialog stays open and shows why.
  if (discountRules.value?.dirty === true && !(await discountRules.value.save())) {
    saving.error.value = 'De inkoopkortingen konden niet worden opgeslagen. Controleer de kortingsregels onder dit formulier.'
    return
  }
  const result: { saved: Supplier | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = current === null ? await createSupplier(input) : await updateSupplier(current.id, input)
  })
  if (!ok || result.saved === null) return
  dialogOpen.value = false
  notice.value = current === null ? `Leverancier ${result.saved.name} is toegevoegd.` : `De gegevens van ${result.saved.name} zijn opgeslagen.`
  await load()
}

function addContact(): void {
  form.value.contacts.push({ name: '', role: 'inkoop', email: '', phone: '', mobile: '' })
}

function removeContact(index: number): void {
  form.value.contacts.splice(index, 1)
}

async function toggleArchive(): Promise<void> {
  const current = editing.value
  if (current === null) return
  const result: { saved: Supplier | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = current.archived ? await restoreSupplier(current.id) : await archiveSupplier(current.id)
  })
  if (!ok || result.saved === null) return
  dialogOpen.value = false
  notice.value = result.saved.archived ? `${result.saved.name} is gearchiveerd.` : `${result.saved.name} is teruggezet.`
  await load()
}

async function onDelete(): Promise<void> {
  const current = editing.value
  if (current === null) return
  if (!confirmDelete.value) {
    confirmDelete.value = true
    return
  }
  const ok = await saving.run(() => deleteSupplier(current.id))
  confirmDelete.value = false
  if (!ok) return
  dialogOpen.value = false
  notice.value = `${current.name} is verwijderd.`
  await load()
}
</script>

<template>
  <UiPageHeader
    title="Leveranciers"
    subtitle="Leveranciers met hun contactpersonen en bestelgegevens."
  >
    <template #actions>
      <UiButton
        v-if="can('inkoop.bewerken')"
        variant="primary"
        @click="openNew"
      >
        + Leverancier
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De leveranciers konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Naam, code, contactpersoon of plaats"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Toon"
        >
          <UiSelect
            :id="id"
            :model-value="status"
            :described-by="describedBy"
            :options="statusOptions"
            @update:model-value="status = $event as SupplierStatus"
          />
        </UiField>
      </UiFormGrid>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="suppliers"
          :row-key="(supplier) => supplier.id"
          caption="Leveranciers"
          :empty="loading ? 'Leveranciers laden…' : 'Geen leveranciers gevonden.'"
        >
          <template #cell-name="{ row }">
            {{ row.name }}
            <UiPill
              v-if="row.archived"
              tone="danger"
            >
              Gearchiveerd
            </UiPill>
          </template>
          <template #cell-contact="{ row }">
            {{ row.contact_name ?? '–' }}
          </template>
          <template #cell-email="{ row }">
            {{ row.email ?? '–' }}
          </template>
          <template #cell-phone="{ row }">
            {{ row.phone ?? '–' }}
          </template>
          <template #cell-city="{ row }">
            {{ row.city ?? '–' }}
          </template>
          <template #cell-actions="{ row }">
            <UiButton
              variant="ghost"
              :aria-label="`${row.name} bewerken`"
              @click="openEdit(row)"
            >
              Bewerken
            </UiButton>
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
        />
      </div>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="dialogOpen"
    :title="editing ? can('inkoop.bewerken') ? `${editing.name} bewerken` : editing.name : 'Nieuwe leverancier'"
  >
    <UiEditArea right="inkoop.bewerken" note>
      <form
        id="supplier-form"
        novalidate
        @submit.prevent="submit"
      >
        <UiFormGrid>
          <UiField
            v-for="field in TEXT_FIELDS"
            :key="field.key"
            v-slot="{ id, describedBy, invalid }"
            :class="{ full: field.full }"
            :label="field.label"
            :required="REQUIRED_FIELDS.includes(field.key)"
            :error="errorOf(field.key)"
          >
            <UiSelect
              v-if="field.key === 'country'"
              :id="id"
              v-model="form.text.country"
              :described-by="describedBy"
              :options="countryOptions(form.text.country)"
            />
            <UiInput
              v-else
              :id="id"
              v-model="form.text[field.key]"
              :type="field.type"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="field.key === 'code' && !canEditCode"
              :placeholder="field.key === 'code' && editing === null ? 'Wordt automatisch ingevuld' : undefined"
              autocomplete="off"
            />
          </UiField>
          <div class="full vat-check">
            <UiButton
              variant="secondary"
              :busy="vatBusy"
              :disabled="form.text.vat_no.trim() === ''"
              @click="checkVat"
            >
              Btw-nummer controleren (VIES)
            </UiButton>
            <p
              v-if="vatError"
              class="vat-note"
              role="alert"
            >
              {{ vatError }}
            </p>
            <p
              v-else-if="vatNote"
              class="vat-note"
            >
              {{ vatNote }}
            </p>
          </div>
          <UiField
            v-slot="{ id, describedBy }"
            label="Taal van de inkooporder"
            hint="PDF en mail aan de leverancier."
            :error="errorOf('language')"
          >
            <UiSelect
              :id="id"
              v-model="form.language"
              :described-by="describedBy"
              :options="languageOptions"
            />
          </UiField>
          <UiField
            v-if="locationOptions.length > 2"
            v-slot="{ id, describedBy, invalid }"
            label="Standaard bezorglocatie"
            hint="Hier levert deze leverancier onze eigen bestellingen af. Per inkooporder kun je een andere locatie kiezen."
            :error="errorOf('delivery_location_id')"
          >
            <UiSelect
              :id="id"
              v-model="form.deliveryLocation"
              :described-by="describedBy"
              :invalid="invalid"
              :options="locationOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Betaaltermijn (dagen)"
            :error="errorOf('payment_days')"
          >
            <UiInput
              :id="id"
              v-model="form.paymentDays"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Standaardkorting (%)"
            hint="Korting op de brutoprijslijst van deze leverancier."
            :error="errorOf('default_discount_pct')"
          >
            <UiInput
              :id="id"
              v-model="form.discount"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Minimale orderwaarde (€)"
            :error="errorOf('min_order_amount_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.minOrder"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Franco vanaf (€)"
            :error="errorOf('franco_amount_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.franco"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Vooruitbetaling"
            :error="errorOf('prepayment')"
          >
            <UiSelect
              :id="id"
              v-model="form.prepayment"
              :described-by="describedBy"
              :options="prepaymentOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Aanbetaling (%)"
            :error="errorOf('deposit_pct')"
          >
            <UiInput
              :id="id"
              v-model="form.depositPct"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Productietijd (dagen)"
            :error="errorOf('production_days')"
          >
            <UiInput
              :id="id"
              v-model="form.productionDays"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Transporttijd (dagen)"
            :error="errorOf('transport_days')"
          >
            <UiInput
              :id="id"
              v-model="form.transportDays"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Incoterm"
            :error="errorOf('incoterm')"
          >
            <UiSelect
              :id="id"
              v-model="form.incoterm"
              :described-by="describedBy"
              :options="incotermOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            class="full"
            label="Notities"
            :error="errorOf('notes')"
          >
            <UiInput
              :id="id"
              v-model="form.notes"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>

          <fieldset class="full contacts">
            <legend>Contactpersonen</legend>
            <div
              v-for="(contact, index) in form.contacts"
              :key="rowKey(contact)"
              class="contact"
            >
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Naam"
                :error="localErrors[`contacts.${index}.name`]"
              >
                <UiInput
                  :id="id"
                  v-model="contact.name"
                  :described-by="describedBy"
                  :invalid="invalid"
                  autocomplete="off"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                label="Functie"
              >
                <UiSelect
                  :id="id"
                  v-model="contact.role"
                  :described-by="describedBy"
                  :options="roleOptions"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                label="E-mailadres"
              >
                <UiInput
                  :id="id"
                  v-model="contact.email"
                  type="email"
                  :described-by="describedBy"
                  autocomplete="off"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                label="Telefoon direct"
              >
                <UiInput
                  :id="id"
                  v-model="contact.phone"
                  type="tel"
                  :described-by="describedBy"
                  autocomplete="off"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                label="Mobiel"
              >
                <UiInput
                  :id="id"
                  v-model="contact.mobile"
                  type="tel"
                  :described-by="describedBy"
                  autocomplete="off"
                />
              </UiField>
              <UiButton
                variant="ghost"
                :aria-label="`Contactpersoon ${index + 1} verwijderen`"
                @click="removeContact(index)"
              >
                Weghalen
              </UiButton>
            </div>
            <UiButton @click="addContact">
              + Contactpersoon
            </UiButton>
          </fieldset>

          <UiAlert
            v-if="confirmDelete"
            class="full"
            tone="warning"
          >
            De leverancier wordt definitief verwijderd. Klik nogmaals om te bevestigen.
          </UiAlert>
          <UiAlert
            v-if="generalError"
            class="full"
            tone="error"
          >
            {{ generalError }}
          </UiAlert>
          <div
            v-if="editing"
            class="full buttons"
          >
            <UiButton
              v-if="can('inkoop.bewerken')"
              :busy="saving.busy.value"
              @click="toggleArchive"
            >
              {{ editing.archived ? 'Terugzetten' : 'Archiveren' }}
            </UiButton>
            <UiButton
              v-if="can('inkoop.volledig')"
              variant="danger"
              :busy="saving.busy.value"
              @click="onDelete"
            >
              {{ confirmDelete ? 'Ja, verwijderen' : 'Verwijderen' }}
            </UiButton>
          </div>
        </UiFormGrid>
      </form>
    </UiEditArea>
    <UiEditArea v-if="editing && can('gegevens.inkoopprijzen')" right="inkoop.bewerken">
      <SupplierDiscountRules
        :key="editing.id"
        ref="discountRules"
        :supplier-id="editing.id"
      />
    </UiEditArea>
    <SupplierLogbook
      v-if="editing"
      :key="`log-${editing.id}`"
      :supplier-id="editing.id"
    />
    <template #actions>
      <UiButton @click="dialogOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        v-if="can('inkoop.bewerken')"
        variant="primary"
        type="submit"
        form="supplier-form"
        :busy="saving.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.list {
  margin-top: 16px;
}

.contacts {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.contact {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 8px;
  align-items: end;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--color-border);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.vat-check {
  display: grid;
  gap: 4px;
  justify-items: start;
}

.vat-note {
  margin: 0;
  font-size: 0.875rem;
}
</style>
