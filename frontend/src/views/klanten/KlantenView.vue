<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  bulkCustomers,
  deleteCustomers,
  createCustomer,
  customersPreload,
  downloadCustomerExport,
  fetchCustomers,
  PER_PAGE,
  type ArchiveFilter,
  type BulkAction,
  type BulkResult,
  type Customer,
  type CustomerGroupFilter,
} from '@/api/klanten'
import { saveFile } from '@/utils/save-file'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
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
import type { SortState } from '@/components/ui/sort'
import { choiceField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

import CustomerFormFields from './CustomerFormFields.vue'
import GuestPrivacyDialog from './GuestPrivacyDialog.vue'
import { emptyCustomerForm, toCustomerInput } from './customer-form'

/**
 * Klanten: the customer list (no CRM), searched, filtered and paged on the server (ADR 0022). A row opens the
 * customer card. A new customer has no sign-in; the invitation is a step on the card.
 */

const route = useRoute()
const router = useRouter()

const customers = ref<Customer[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)

const search = ref('')
const exporting = ref(false)
const groupFilter = ref<CustomerGroupFilter>('')
const archiveFilter = ref<ArchiveFilter>('verberg')
const page = ref(1)
const pageSize = ref(PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

const mayManage = computed(() => can('beheer'))
const guestOpen = ref(false)

const columns = [
  { key: 'select', label: '', width: 'small' as const },
  { key: 'name', label: 'Naam' },
  { key: 'company_name', label: 'Bedrijf' },
  { key: 'address', label: 'Adres' },
  { key: 'email', label: 'E-mail', right: 'gegevens.klantcontact' },
  { key: 'phone', label: 'Telefoon', right: 'gegevens.klantcontact' },
  { key: 'group', label: 'Groep' },
]

const groupOptions = [
  { value: '', label: 'Alle klanten' },
  { value: 'particulier', label: 'Particulier' },
  { value: 'zakelijk', label: 'Zakelijk' },
  { value: 'groothandel', label: 'Groothandel' },
  { value: 'aanvraag', label: 'Aanvraag zakelijk' },
]
const archiveOptions = [
  { value: 'verberg', label: 'Actieve klanten' },
  { value: 'alleen', label: 'Gearchiveerd' },
  { value: 'alles', label: 'Alles' },
]

function groupLabel(customer: Customer): string {
  if (customer.wholesale) return 'Groothandel'
  return customer.customer_group === 'zakelijk' ? 'Zakelijk' : 'Particulier'
}

// Bulk actions on the ticked customers of the current page.
const selected = ref<string[]>([])
const bulkResult = ref<BulkResult | null>(null)
const bulkError = ref<string | null>(null)
const bulkBusy = ref(false)
const allSelected = computed(() => customers.value.length > 0 && selected.value.length === customers.value.length)

function toggle(id: string, on: boolean): void {
  selected.value = on ? [...selected.value, id] : selected.value.filter((other) => other !== id)
}

function toggleAll(on: boolean): void {
  selected.value = on ? customers.value.map((customer) => customer.id) : []
}

async function runBulk(action: BulkAction, password?: string): Promise<boolean> {
  bulkBusy.value = true
  bulkError.value = null
  try {
    if (action === 'delete') {
      bulkResult.value = await deleteCustomers(selected.value, password ?? '')
      selected.value = []
    } else {
      bulkResult.value = await bulkCustomers(action, selected.value)
    }
    await load()
    return true
  } catch (error) {
    bulkError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    return false
  } finally {
    bulkBusy.value = false
  }
}

// Deleting for good: administrators only, with the password again (the old "Verwijderen…").
const deleteOpen = ref(false)
const deletePassword = ref('')

function openDelete(): void {
  deletePassword.value = ''
  bulkError.value = null
  deleteOpen.value = true
}

async function confirmDelete(): Promise<void> {
  const done = await runBulk('delete', deletePassword.value)
  deletePassword.value = ''
  if (done) deleteOpen.value = false
}

const BULK_DONE: Record<BulkAction, string> = {
  archive: 'klanten gearchiveerd',
  restore: 'klanten uit het archief gehaald',
  delete: 'klanten verwijderd',
}

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer filter.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchCustomers({ search: search.value, group: groupFilter.value, archive: archiveFilter.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    customers.value = result.data
    total.value = result.total
    selected.value = []
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

const { filtered } = useListAddress({
  zoek: textField(search),
  groep: choiceField(groupFilter, groupOptions),
  archief: choiceField(archiveFilter, archiveOptions),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(async () => {
  // Links from the old app point to klanten/?id=<id>: go straight to that card.
  const oldLink = route.query.id
  if (typeof oldLink === 'string' && oldLink !== '') {
    await router.replace({ name: 'customer', params: { id: oldLink } })
    return
  }
  // The page loaded ahead is the plain first page.
  if (filtered) {
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const firstPage = await customersPreload.take()
    if (current !== requestNumber) return
    customers.value = firstPage.data
    total.value = firstPage.total
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})

// New customer.
const newOpen = ref(false)
const newForm = ref(emptyCustomerForm())
const creating = useSubmit()
const newGeneralError = computed(() => (Object.keys(creating.fieldErrors.value).length > 0 ? null : creating.error.value))

/** Downloads the customers of the current search and filters as an Excel file. */
async function exportExcel(): Promise<void> {
  exporting.value = true
  try {
    const file = await downloadCustomerExport({ search: search.value, group: groupFilter.value, archive: archiveFilter.value })
    saveFile(file.blob, file.filename)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    exporting.value = false
  }
}

function openNew(): void {
  newForm.value = emptyCustomerForm()
  creating.error.value = null
  creating.fieldErrors.value = {}
  newOpen.value = true
}

async function submitNew(): Promise<void> {
  const result: { created: Customer | null } = { created: null }
  const ok = await creating.run(async () => {
    result.created = await createCustomer(toCustomerInput(newForm.value))
  })
  if (!ok || result.created === null) return
  newOpen.value = false
  await router.push({ name: 'customer', params: { id: result.created.id } })
}
</script>

<template>
  <UiPageHeader
    title="Klanten"
    subtitle="Je klanten op één plek. Een klant kan een inlog hebben (webshop en klantportaal) maar hoeft dat niet: dan staat hij hier gewoon als adresboek voor offertes, werkorders en facturen."
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De klanten konden niet worden geladen: {{ loadError }}
  </UiAlert>

  <div class="klanten-filters">
    <UiInput
      id="k-search"
      v-model="search"
      class="grow"
      type="search"
      aria-label="Zoeken"
      placeholder="Zoek op naam, bedrijf, e-mail, telefoon of adres"
      autocomplete="off"
    />
    <UiSelect
      id="k-group"
      class="auto"
      aria-label="Klantgroep"
      :model-value="groupFilter"
      :options="groupOptions"
      @update:model-value="groupFilter = $event as CustomerGroupFilter"
    />
    <UiSelect
      id="k-archive"
      class="auto"
      aria-label="Archief"
      :model-value="archiveFilter"
      :options="archiveOptions"
      @update:model-value="archiveFilter = $event as ArchiveFilter"
    />
    <UiButton
      v-if="can('klanten.bewerken')"
      variant="primary"
      @click="openNew"
    >
      Nieuwe klant
    </UiButton>
    <UiButton
      v-if="can('klanten.exporteren')"
      :disabled="exporting"
      @click="exportExcel"
    >
      Exporteer naar Excel
    </UiButton>
    <RouterLink
      class="klanten-import"
      :to="{ name: 'customer-import' }"
      title="Klanten uit een Excel-bestand toevoegen of bijwerken, met eerst een controle"
    >
      Importeren uit Excel
    </RouterLink>
    <RouterLink
      v-if="can('instellingen.inzien')"
      class="klanten-import"
      :to="{ name: 'customer-sign-ups' }"
      title="Zakelijke aanmeldingen uit de webshop in een prijsgroep indelen"
    >
      Nieuwe aanmeldingen
    </RouterLink>
    <UiButton
      v-if="mayManage"
      class="small"
      title="Inzage of wissen voor een webshopgast zonder klantkaart, op e-mailadres (AVG)"
      @click="guestOpen = true"
    >
      Gastgegevens (AVG)
    </UiButton>
  </div>

  <div class="klanten-bulk">
    <b>{{ selected.length }} {{ selected.length === 1 ? 'klant' : 'klanten' }} geselecteerd</b>
    <UiButton
      v-if="can('klanten.volledig')"
      class="small"
      :busy="bulkBusy"
      @click="runBulk('archive')"
    >
      Archiveren
    </UiButton>
    <UiButton
      v-if="archiveFilter !== 'verberg' && can('klanten.volledig')"
      class="small"
      :busy="bulkBusy"
      @click="runBulk('restore')"
    >
      Terughalen
    </UiButton>
    <UiButton
      v-if="mayManage"
      variant="danger"
      class="small"
      @click="openDelete"
    >
      Verwijderen…
    </UiButton>
    <UiButton
      class="small"
      @click="selected = []"
    >
      Selectie wissen
    </UiButton>
  </div>
  <UiAlert
    v-if="bulkError"
    tone="error"
  >
    {{ bulkError }}
  </UiAlert>
  <UiAlert
    v-else-if="bulkResult"
    :tone="bulkResult.blocked.length > 0 ? 'warning' : 'success'"
  >
    {{ bulkResult.done }} {{ BULK_DONE[bulkResult.action] }}.
    <ul v-if="bulkResult.blocked.length > 0">
      <li
        v-for="item in bulkResult.blocked"
        :key="item.id"
      >
        {{ item.name }}: {{ item.reason }}
      </li>
    </ul>
  </UiAlert>

  <div
    :aria-busy="loading ? 'true' : 'false'"
  >
    <UiTable
      v-model:row-sort="sort"
      :columns="columns"
      :rows="customers"
      :row-key="(customer) => customer.id"
      :row-to="(customer) => ({ name: 'customer', params: { id: customer.id } })"
      caption="Klanten"
      :empty="loading ? 'Klanten laden…' : 'Geen klanten gevonden.'"
    >
      <template #head-select>
        <input
          type="checkbox"
          aria-label="Alles op deze pagina kiezen"
          :checked="allSelected"
          @change="toggleAll(($event.target as HTMLInputElement).checked)"
        >
      </template>
      <template #cell-select="{ row }">
        <input
          type="checkbox"
          :aria-label="`${row.name} kiezen`"
          :checked="selected.includes(row.id)"
          @change="toggle(row.id, ($event.target as HTMLInputElement).checked)"
        >
      </template>
      <template #cell-name="{ row }">
        <RouterLink
          class="name"
          :to="{ name: 'customer', params: { id: row.id } }"
        >
          {{ row.name }}
        </RouterLink>
        <UiPill
          v-if="row.archived"
          tone="neutral"
        >
          {{ row.anonymized ? 'Gewist' : 'Gearchiveerd' }}
        </UiPill>
      </template>
      <template #cell-group="{ row }">
        <UiPill :tone="row.wholesale ? 'warning' : row.customer_group === 'zakelijk' ? 'info' : 'neutral'">
          {{ groupLabel(row) }}
        </UiPill>
        <UiPill
          v-if="row.business_requested"
          tone="warning"
        >
          Aanvraag zakelijk
        </UiPill>
      </template>
    </UiTable>
    <UiPager
      v-model:page="page"
      v-model:page-size="pageSize"
      :total="total"
      unit="klanten"
      simple
    />
  </div>

  <UiDialog
    v-model:open="deleteOpen"
    title="Klanten verwijderen"
  >
    <form
      id="delete-customers-form"
      novalidate
      @submit.prevent="confirmDelete"
    >
      <p>
        {{ selected.length }} {{ selected.length === 1 ? 'klant' : 'klanten' }} definitief verwijderen? Dat kan niet ongedaan worden gemaakt.
        Klanten met offertes, werkorders, facturen, bestellingen of meldingen worden overgeslagen (bewaarplicht), net als klanten met een inlog.
      </p>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Uw wachtwoord"
      >
        <UiInput
          :id="id"
          v-model="deletePassword"
          type="password"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="current-password"
        />
      </UiField>
      <UiAlert
        v-if="bulkError"
        tone="error"
      >
        {{ bulkError }}
      </UiAlert>
    </form>
    <template #actions>
      <UiButton @click="deleteOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        type="submit"
        form="delete-customers-form"
        variant="danger"
        :busy="bulkBusy"
        :disabled="deletePassword === ''"
      >
        Definitief verwijderen
      </UiButton>
    </template>
  </UiDialog>

  <GuestPrivacyDialog
    v-if="mayManage"
    v-model:open="guestOpen"
  />

  <UiDialog
    v-model:open="newOpen"
    title="Nieuwe klant"
  >
    <form
      id="new-customer-form"
      novalidate
      @submit.prevent="submitNew"
    >
      <UiFormGrid>
        <CustomerFormFields
          v-model="newForm"
          id-prefix="new"
          :may-manage="mayManage"
          :field-error="creating.fieldError"
        />
        <UiAlert
          v-if="newGeneralError"
          class="full"
          tone="error"
        >
          {{ newGeneralError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="newOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="new-customer-form"
        :busy="creating.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.klanten-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
  margin-bottom: 10px;
}

.klanten-filters .grow {
  flex: 1 1 260px;
  width: auto;
}

.klanten-filters .auto {
  flex: 0 0 auto;
  width: auto;
}

.klanten-import {
  min-height: 0;
  cursor: pointer;
  padding: 7px 12px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;
}

.klanten-bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 10px;
  padding: 8px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-bulk-bg);
}

.klanten-bulk .small {
  padding: 3px 8px;
  font-size: 13px;
}

.name {
  color: var(--at-navy);
  font-weight: 700;
  text-decoration: none;
}

.name:hover {
  text-decoration: underline;
}

input[type='checkbox'] {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--at-green);
}
</style>
