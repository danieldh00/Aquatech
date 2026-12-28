<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { formatDate } from '@/api/purchasing'
import {
  fetchShipments,
  pickupWarning,
  SHIPMENT_STATUS_LABELS,
  SHIPMENT_STATUSES,
  shipmentTone,
  TRANSPORT_TYPE_LABELS,
  type Shipment,
  type ShipmentFilter,
} from '@/api/shipments'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'
import type { SortState } from '@/components/ui/sort'
import { choiceField, rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Inkoop > Zendingen: the physical transports behind purchase orders, soonest expected arrival first. Melding: TAK-0033.
 */

const router = useRouter()

const shipments = ref<Shipment[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const status = ref<ShipmentFilter>('open')
const sort = ref<SortState | undefined>(undefined)

const statusOptions = [
  { value: 'open', label: 'Open' },
  ...SHIPMENT_STATUSES.map((value) => ({ value, label: SHIPMENT_STATUS_LABELS[value] })),
  { value: 'alle', label: 'Alle statussen' },
]

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'status', label: 'Status' },
  { key: 'transport', label: 'Vervoer', sortKey: 'transport_type' },
  { key: 'container', label: 'Container / BL', sortKey: 'container_number' },
  { key: 'arrival', label: 'Aankomst' },
  { key: 'delivery', label: 'Levering magazijn' },
  { key: 'pickup', label: 'Uiterste ophaaldatum' },
]

let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchShipments(status.value)
    if (current !== requestNumber) return
    shipments.value = result
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

useListAddress({ status: choiceField(status, statusOptions), sorteer: rowSortField(sort, () => columns) }, { load })

onMounted(load)
</script>

<template>
  <UiPageHeader
    title="Zendingen"
    subtitle="Het fysieke transport van inkooporders: verwachte leverdatum, container en uiterste ophaaldatum."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De zendingen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <div class="art-filters">
      <UiSelect
        id="zd-status"
        class="auto"
        aria-label="Status"
        :model-value="status"
        :options="statusOptions"
        @update:model-value="status = $event as ShipmentFilter"
      />
      <span class="spacer" />
      <UiButton
        v-if="can('inkoop.bewerken')"
        variant="primary"
        @click="router.push({ name: 'shipment', params: { id: 'nieuw' } })"
      >
        + Zending
      </UiButton>
    </div>

    <div :aria-busy="loading ? 'true' : 'false'">
      <UiTable
        v-model:row-sort="sort"
        :columns="columns"
        :rows="shipments"
        :row-key="(shipment) => shipment.id"
        :row-to="(shipment) => ({ name: 'shipment', params: { id: shipment.id } })"
        caption="Zendingen"
        :empty="loading ? 'Zendingen laden…' : 'Geen zendingen gevonden.'"
      >
        <template #cell-number="{ row }">
          <RouterLink :to="{ name: 'shipment', params: { id: row.id } }">
            {{ row.number }}
          </RouterLink>
        </template>
        <template #cell-status="{ row }">
          <UiPill :tone="shipmentTone(row.status)">
            {{ SHIPMENT_STATUS_LABELS[row.status] }}
          </UiPill>
        </template>
        <template #cell-transport="{ row }">
          {{ TRANSPORT_TYPE_LABELS[row.transport_type] }}
        </template>
        <template #cell-container="{ row }">
          {{ row.container_number || row.bill_of_lading || '–' }}
        </template>
        <template #cell-arrival="{ row }">
          {{ formatDate(row.schedule.arrival_on) }}{{ row.schedule.arrival_actual ? ' (aangekomen)' : '' }}
        </template>
        <template #cell-delivery="{ row }">
          {{ formatDate(row.schedule.delivery_on) }}
        </template>
        <template #cell-pickup="{ row }">
          {{ formatDate(row.schedule.pickup_deadline_on) }}
          <UiPill
            v-if="pickupWarning(row.schedule) && row.status !== 'ontvangen' && row.status !== 'geannuleerd'"
            tone="warning"
          >
            {{ pickupWarning(row.schedule) }}
          </UiPill>
        </template>
      </UiTable>
    </div>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.stack > * {
  min-width: 0;
}
</style>
