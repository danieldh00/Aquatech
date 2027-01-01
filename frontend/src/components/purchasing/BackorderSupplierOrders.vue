<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchCustomerOrders, type CustomerOrder } from '@/api/customerOrders'
import { ApiError } from '@/api/errors'
import { parcelStatus } from '@/api/parcels'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'

/**
 * Supplier orders for customer orders in the Backorders tab (Melding: TAK-0094, from TAK-0022): one row per purchase
 * order with the customer order, supplier and a status (Concept, Verstuurd, Track & trace, Ontvangen), filterable on
 * supplier and status. Only shown to users with the right `voorraad` (the caller checks that).
 */

type Stage = 'concept' | 'verstuurd' | 'track' | 'ontvangen'

const STAGE_LABELS: Record<Stage, string> = { concept: 'Concept', verstuurd: 'Verstuurd', track: 'Track & trace', ontvangen: 'Ontvangen' }

const orders = ref<CustomerOrder[]>([])
const loadError = ref<string | null>(null)
const supplierFilter = ref('')
const stageFilter = ref('')

const columns = [
  { key: 'number', label: 'Inkooporder' },
  { key: 'customer', label: 'Klantorder' },
  { key: 'supplier', label: 'Leverancier' },
  { key: 'stage', label: 'Status' },
  { key: 'tracking', label: 'Track & trace' },
]

/** The step an order is in: concept, mailed, with track & trace, or received. */
function stageOf(order: CustomerOrder): Stage {
  if (order.status === 'ontvangen' || order.status === 'deels_ontvangen') return 'ontvangen'
  if ((order.parcels ?? []).length > 0) return 'track'
  if (order.status === 'besteld' || order.mail_sent_at != null) return 'verstuurd'
  return 'concept'
}

const supplierOptions = computed(() => {
  const names = [...new Set(orders.value.map((order) => order.supplier.name))].sort((left, right) => left.localeCompare(right, 'nl'))
  return [{ value: '', label: 'Alle leveranciers' }, ...names.map((name) => ({ value: name, label: name }))]
})
const stageOptions = [{ value: '', label: 'Alle statussen' }, ...(Object.keys(STAGE_LABELS) as Stage[]).map((stage) => ({ value: stage, label: STAGE_LABELS[stage] }))]

const shown = computed(() => orders.value.filter((order) => (supplierFilter.value === '' || order.supplier.name === supplierFilter.value) && (stageFilter.value === '' || stageOf(order) === stageFilter.value)))

onMounted(async () => {
  try {
    orders.value = await fetchCustomerOrders(null)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiCard title="Bestellingen bij leveranciers voor klantorders">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De leveranciersbestellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <div class="sl-filters">
      <UiSelect
        v-model="supplierFilter"
        :options="supplierOptions"
        aria-label="Filter op leverancier"
      />
      <UiSelect
        v-model="stageFilter"
        :options="stageOptions"
        aria-label="Filter op status"
      />
    </div>
    <UiTable
      :columns="columns"
      :rows="shown"
      :row-key="(order) => order.id"
      caption="Leveranciersbestellingen voor klantorders"
      empty="Geen leveranciersbestellingen voor klantorders."
    >
      <template #cell-number="{ row }">
        <RouterLink :to="{ name: 'purchase-order', params: { id: row.id } }">
          {{ row.number }}
        </RouterLink>
      </template>
      <template #cell-customer="{ row }">
        <RouterLink
          v-if="row.web_order_id"
          :to="{ name: 'order', params: { id: row.web_order_id } }"
        >
          {{ row.web_order_number }}
        </RouterLink>
      </template>
      <template #cell-supplier="{ row }">
        {{ row.supplier.name }}
      </template>
      <template #cell-stage="{ row }">
        <UiPill :tone="stageOf(row) === 'concept' ? 'warning' : 'success'">
          {{ STAGE_LABELS[stageOf(row)] }}
        </UiPill>
      </template>
      <template #cell-tracking="{ row }">
        {{ (row.parcels ?? []).map((parcel) => parcelStatus(parcel)).join(', ') }}
      </template>
    </UiTable>
  </UiCard>
</template>
