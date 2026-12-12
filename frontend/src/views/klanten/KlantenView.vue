<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  createCustomer,
  customersPreload,
  fetchCustomers,
  loginLabel,
  PER_PAGE,
  type ArchiveFilter,
  type Customer,
  type CustomerGroupFilter,
} from '@/api/klanten'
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

import CustomerFormFields from './CustomerFormFields.vue'
import { emptyCustomerForm, toCustomerInput } from './customer-form'

/**
 * Klanten: the customer list (no CRM), searched, filtered and paged on the server (ADR 0022). A row opens the
 * customer card. A new customer has no sign-in; the invitation is a step on the card.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const route = useRoute()
const router = useRouter()

const customers = ref<Customer[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)

const search = ref('')
const groupFilter = ref<CustomerGroupFilter>('')
const archiveFilter = ref<ArchiveFilter>('verberg')
const page = ref(1)
const pageSize = ref(PER_PAGE)

const mayManage = computed(() => can('beheer'))

const columns = [
  { key: 'name', label: 'Naam' },
  { key: 'contact', label: 'Contact' },
  { key: 'group', label: 'Klantgroep' },
  { key: 'login', label: 'Inlog' },
]

const groupOptions = [
  { value: '', label: 'Alle klanten' },
  { value: 'particulier', label: 'Particulier' },
  { value: 'zakelijk', label: 'Zakelijk' },
  { value: 'groothandel', label: 'Groothandel' },
  { value: 'aanvraag', label: 'Vraagt zakelijk account' },
]
const archiveOptions = [
  { value: 'verberg', label: 'Zonder archief' },
  { value: 'alleen', label: 'Alleen archief' },
  { value: 'alles', label: 'Alles' },
]

function groupLabel(customer: Customer): string {
  if (customer.wholesale) return 'Groothandel'
  return customer.customer_group === 'zakelijk' ? 'Zakelijk' : 'Particulier'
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
watch([groupFilter, archiveFilter], () => {
  page.value = 1
  void load()
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  // Links from the old app point to klanten/?id=<id>: go straight to that card.
  const oldLink = route.query.id
  if (typeof oldLink === 'string' && oldLink !== '') {
    await router.replace({ name: 'customer', params: { id: oldLink } })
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
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

// New customer.
const newOpen = ref(false)
const newForm = ref(emptyCustomerForm())
const creating = useSubmit()
const newGeneralError = computed(() => (Object.keys(creating.fieldErrors.value).length > 0 ? null : creating.error.value))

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
    subtitle="Klanten voor offertes, werkorders en facturen. Een klant kan zonder inlog bestaan."
  >
    <template #actions>
      <UiButton
        variant="primary"
        @click="openNew"
      >
        Nieuwe klant
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De klanten konden niet worden geladen: {{ loadError }}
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
            placeholder="Naam, bedrijf, e-mail, telefoon of adres"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Klantgroep"
        >
          <UiSelect
            :id="id"
            :model-value="groupFilter"
            :described-by="describedBy"
            :options="groupOptions"
            @update:model-value="groupFilter = $event as CustomerGroupFilter"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Archief"
        >
          <UiSelect
            :id="id"
            :model-value="archiveFilter"
            :described-by="describedBy"
            :options="archiveOptions"
            @update:model-value="archiveFilter = $event as ArchiveFilter"
          />
        </UiField>
      </UiFormGrid>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="customers"
          :row-key="(customer) => customer.id"
          caption="Klanten"
          :empty="loading ? 'Klanten laden…' : 'Geen klanten gevonden.'"
        >
          <template #cell-name="{ row }">
            <RouterLink
              class="name"
              :to="{ name: 'customer', params: { id: row.id } }"
            >
              {{ row.name }}
            </RouterLink>
            <span
              v-if="row.company_name"
              class="sub"
            >{{ row.company_name }}</span>
            <UiPill
              v-if="row.archived"
              tone="neutral"
            >
              Gearchiveerd
            </UiPill>
          </template>
          <template #cell-contact="{ row }">
            <span class="sub">{{ row.email ?? '' }}</span>
            <span class="sub">{{ row.phone ?? '' }}</span>
          </template>
          <template #cell-group="{ row }">
            {{ groupLabel(row) }}
            <UiPill
              v-if="row.business_requested"
              tone="info"
            >
              Vraagt zakelijk
            </UiPill>
          </template>
          <template #cell-login="{ row }">
            <UiPill :tone="loginLabel(row.login).tone">
              {{ loginLabel(row.login).label }}
            </UiPill>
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
.stack {
  display: grid;
  gap: 16px;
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
