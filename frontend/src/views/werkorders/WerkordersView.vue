<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  fetchWorkOrders,
  formatMinutes,
  PER_PAGE,
  STATUS_FILTERS,
  statusTone,
  workOrderDate,
  workOrdersPreload,
  type StatusFilter,
  type WorkOrderItem,
} from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'

import './workorders.css'

/**
 * Werkorders (ADR 0080): the work orders, open ones first by planned date, with search, status and "only mine".
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const router = useRouter()

const workOrders = ref<WorkOrderItem[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const status = ref<StatusFilter>('open_all')
const mine = ref('')
const page = ref(1)
const pageSize = ref(PER_PAGE)

const MINE_OPTIONS = [
  { value: '', label: 'Iedereen' },
  { value: '1', label: 'Alleen mijn werkorders' },
]

const columns = [
  { key: 'number', label: 'Werkorder' },
  { key: 'customer', label: 'Klant' },
  { key: 'status', label: 'Status' },
  { key: 'planned', label: 'Gepland' },
  { key: 'progress', label: 'Voortgang', align: 'right' as const },
]

// Only the answer of the newest request counts.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchWorkOrders({ search: search.value, status: status.value, mine: mine.value === '1', page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    workOrders.value = result.data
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
    if (page.value === 1) void load()
    else page.value = 1
  }, SEARCH_DELAY_MS)
})
watch([status, mine], () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  const current = ++requestNumber
  try {
    const firstPage = await workOrdersPreload.take()
    if (current !== requestNumber) return
    workOrders.value = firstPage.data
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

/** "12 dec 2026 · 08:00" or "Niet ingepland". */
function plannedText(workOrder: WorkOrderItem): string {
  if (workOrder.planned_date === null) return 'Niet ingepland'
  const day = workOrderDate(workOrder.planned_date)
  return workOrder.start_time ? `${day} · ${workOrder.start_time}` : day
}
</script>

<template>
  <UiPageHeader
    title="Werkorders"
    subtitle="Uitvoering met werkstappen, uren en materiaal."
  >
    <template #actions>
      <UiButton @click="router.push({ name: 'timesheet' })">
        Urenstaat
      </UiButton>
      <UiButton
        variant="primary"
        @click="router.push({ name: 'workorder', params: { id: 'nieuw' } })"
      >
        Nieuwe werkorder
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="wo-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De werkorders konden niet worden geladen: {{ loadError }}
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
            placeholder="Nummer, klant, adres of omschrijving"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Status"
        >
          <UiSelect
            :id="id"
            v-model="status"
            :described-by="describedBy"
            :options="STATUS_FILTERS"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Uitvoerder"
        >
          <UiSelect
            :id="id"
            v-model="mine"
            :described-by="describedBy"
            :options="MINE_OPTIONS"
          />
        </UiField>
      </UiFormGrid>

      <div
        class="wo-list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="workOrders"
          :row-key="(workOrder) => workOrder.id"
          caption="Werkorders"
          :empty="loading ? 'Werkorders laden…' : 'Geen werkorders gevonden.'"
        >
          <template #cell-number="{ row }">
            <RouterLink
              class="wo-name"
              :to="{ name: 'workorder', params: { id: row.id } }"
            >
              {{ row.number }}
            </RouterLink>
            <span class="wo-sub">{{ row.title || row.summary }}</span>
          </template>
          <template #cell-customer="{ row }">
            <span class="wo-name">{{ row.customer_name || '–' }}</span>
            <span
              v-if="row.address"
              class="wo-sub"
            >{{ row.address }}</span>
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusTone(row.status)">
              {{ row.status_label }}
            </UiPill>
          </template>
          <template #cell-planned="{ row }">
            {{ plannedText(row) }}
            <span
              v-if="row.assignee_name"
              class="wo-sub"
            >{{ row.assignee_name }}</span>
          </template>
          <template #cell-progress="{ row }">
            {{ row.progress.done }}/{{ row.progress.steps }} stappen
            <span class="wo-sub">{{ formatMinutes(row.logged.minutes) }} geboekt</span>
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
</template>
