<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { debtorsPreload, downloadDebtorExport, fetchDebtors, PER_PAGE, updateDebtor, type Debtor } from '@/api/klanten'
import { invoiceDate } from '@/api/invoices'
import { formatCents } from '@/utils/money'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import SalesTabs from '../sales/SalesTabs.vue'
import { INVOICE_SUBTITLE, INVOICE_TABS, INVOICE_TITLE } from '../facturen/invoice-tabs'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { saveFile } from '@/utils/save-file'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

/**
 * Debiteuren: the invoicing parties with their debtor number (ADR 0022). A debtor comes into being when an invoice is
 * made final; here only its details can be corrected. Amounts and open invoices follow with the domain Facturen.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const route = useRoute()

const initialSearch = typeof route.query.q === 'string' ? route.query.q : ''

const debtors = ref<Debtor[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref(initialSearch)
const page = ref(1)
const pageSize = ref(PER_PAGE)

/** The town of an address: its last line without the postcode, as the old overview shows it. */
function placeOf(address: string | null): string {
  const lastLine = (address ?? '').split('\n').pop() ?? ''
  return lastLine.replace(/^\d{4}\s?[A-Z]{2}\s+/, '').trim()
}

const exporting = ref(false)

/** Downloads the debtors of the current search as an Excel file. */
async function exportExcel(): Promise<void> {
  exporting.value = true
  try {
    const file = await downloadDebtorExport(search.value)
    saveFile(file.blob, file.filename)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    exporting.value = false
  }
}

const mayOpenCustomer = computed(() => can('klanten.inzien'))

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'name', label: 'Naam' },
  { key: 'email', label: 'E-mail' },
  { key: 'place', label: 'Plaats' },
  { key: 'source', label: 'Bron' },
  { key: 'invoices', label: 'Facturen', align: 'right' as const },
  { key: 'open', label: 'Openstaand', align: 'right' as const },
  { key: 'last', label: 'Laatste factuur', sortKey: 'last_invoice' },
  { key: 'actions', label: 'Acties' },
]

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer search.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchDebtors({ search: search.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    debtors.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, SEARCH_DELAY_MS)
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  // A search from the customer card is not the warmed first page: load it directly.
  if (initialSearch !== '') {
    // Drain the warmed first page, so a later visit does not get this stale answer.
    debtorsPreload.take().catch(() => undefined)
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const firstPage = await debtorsPreload.take()
    if (current !== requestNumber) return
    debtors.value = firstPage.data
    total.value = firstPage.total
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

// Edit a debtor.
interface DebtorForm {
  name: string
  contact: string
  address: string
  email: string
  phone: string
  vat_number: string
}

const editing = ref<Debtor | null>(null)
const editOpen = ref(false)
const form = ref<DebtorForm>({ name: '', contact: '', address: '', email: '', phone: '', vat_number: '' })
const saving = useSubmit()
const editGeneralError = computed(() => (Object.keys(saving.fieldErrors.value).length > 0 ? null : saving.error.value))

function openEdit(debtor: Debtor): void {
  editing.value = debtor
  form.value = {
    name: debtor.name,
    contact: debtor.contact ?? '',
    address: debtor.address ?? '',
    email: debtor.email ?? '',
    phone: debtor.phone ?? '',
    vat_number: debtor.vat_number ?? '',
  }
  saving.error.value = null
  saving.fieldErrors.value = {}
  editOpen.value = true
}

/** An empty field is sent as null, so the server clears it. */
function orNull(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

async function submitEdit(): Promise<void> {
  const debtor = editing.value
  if (debtor === null) return
  const result: { saved: Debtor | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await updateDebtor(debtor.id, {
      name: form.value.name.trim(),
      contact: orNull(form.value.contact),
      address: orNull(form.value.address),
      email: orNull(form.value.email),
      phone: orNull(form.value.phone),
      vat_number: orNull(form.value.vat_number),
    })
  })
  const saved = result.saved
  if (!ok || saved === null) return
  // The answer has no invoice totals: those of the row stay.
  debtors.value = debtors.value.map((row) => (row.id === saved.id ? { ...row, ...saved } : row))
  editOpen.value = false
}
</script>

<template>
  <UiPageHeader
    :title="INVOICE_TITLE"
    :subtitle="INVOICE_SUBTITLE"
  />

  <SalesTabs
    label="Facturen"
    current="debtors"
    :items="INVOICE_TABS"
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De debiteuren konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Naam, e-mail of debiteurnummer"
            autocomplete="off"
          />
        </UiField>
        <div class="export">
          <UiButton
            :disabled="exporting"
            @click="exportExcel"
          >
            Exporteer naar Excel
          </UiButton>
        </div>
      </UiFormGrid>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="debtors"
          :row-key="(debtor) => debtor.id"
          caption="Debiteuren"
          :empty="loading ? 'Debiteuren laden…' : 'Geen debiteuren gevonden.'"
        >
          <template #cell-number="{ row }">
            {{ row.number }}
          </template>
          <template #cell-name="{ row }">
            <RouterLink
              v-if="row.customer_id && mayOpenCustomer"
              class="name"
              :to="{ name: 'customer', params: { id: row.customer_id } }"
            >
              {{ row.name }}
            </RouterLink>
            <span
              v-else
              class="name"
            >{{ row.name }}</span>
            <span
              v-if="row.contact"
              class="sub"
            >t.a.v. {{ row.contact }}</span>
          </template>
          <template #cell-email="{ row }">
            {{ row.email ?? '–' }}
          </template>
          <template #cell-place="{ row }">
            {{ placeOf(row.address) || '–' }}
          </template>
          <template #cell-source="{ row }">
            {{ row.source_label }}
          </template>
          <template #cell-invoices="{ row }">
            {{ row.invoice_count ?? 0 }}
          </template>
          <template #cell-open="{ row }">
            <b v-if="row.open_cents">{{ formatCents(row.open_cents) }}</b>
            <span
              v-else
              class="sub"
            >–</span>
          </template>
          <template #cell-last="{ row }">
            {{ invoiceDate(row.last_invoice ?? null) || '–' }}
          </template>
          <template #cell-actions="{ row }">
            <UiButton v-if="can('facturen.bewerken')" @click="openEdit(row)">
              Wijzigen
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
    v-model:open="editOpen"
    :title="editing ? `Debiteur ${editing.number} wijzigen` : 'Debiteur wijzigen'"
  >
    <form
      id="debtor-form"
      novalidate
      @submit.prevent="submitEdit"
    >
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Naam"
          required
          :error="saving.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Contactpersoon"
          :error="saving.fieldError('contact')"
        >
          <UiInput
            :id="id"
            v-model="form.contact"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Btw-nummer"
          :error="saving.fieldError('vat_number')"
        >
          <UiInput
            :id="id"
            v-model="form.vat_number"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="E-mail"
          :error="saving.fieldError('email')"
        >
          <UiInput
            :id="id"
            v-model="form.email"
            type="email"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Telefoon"
          :error="saving.fieldError('phone')"
        >
          <UiInput
            :id="id"
            v-model="form.phone"
            type="tel"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Adres"
          hint="Zoals het op de factuur staat."
          :error="saving.fieldError('address')"
        >
          <UiTextarea
            :id="id"
            v-model="form.address"
            :rows="3"
            :maxlength="400"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiAlert
          v-if="editGeneralError"
          class="full"
          tone="error"
        >
          {{ editGeneralError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="editOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="debtor-form"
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

.export {
  align-self: end;
}

.list {
  margin-top: 16px;
}

.name {
  display: block;
  min-height: 24px;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.sub {
  display: block;
  color: var(--color-text-muted);
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}
</style>
