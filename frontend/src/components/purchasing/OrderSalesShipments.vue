<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { formatDate } from '@/api/purchasing'
import { fetchSalesShipments, SALES_SHIPMENT_STATUS_LABELS, salesShipmentTone, TRANSPORT_MODE_LABELS, type SalesShipmentSummary } from '@/api/sales-shipments'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can } from '@/session'

/**
 * The shipments of a sales order that do not go by courier (Melding: TAK-0034): external carrier or own transport.
 * The button starts a new shipment for this order; only for users with the right `voorraad`.
 */

const props = defineProps<{
  orderId: string
  /** The work order delivers the material (status "Via werkorder"), so a shipment is not possible (Melding: TAK-0404). */
  viaWorkOrder?: boolean
  /** A cancelled order gets no new shipment; the existing ones stay visible (Melding: TAK-0440). */
  cancelled?: boolean
}>()

const router = useRouter()
const shipments = ref<SalesShipmentSummary[] | null>(null)
const loadError = ref<string | null>(null)
const emptyText = computed(() => {
  if (props.viaWorkOrder) return 'Geen zending nodig: deze bestelling loopt via een werkorder, die het materiaal levert.'
  return props.cancelled ? 'Geen zending: deze bestelling is geannuleerd.' : 'Nog geen zending. Koerierszendingen lopen via de orderpick.'
})

onMounted(async () => {
  try {
    shipments.value = await fetchSalesShipments({ webOrderId: props.orderId })
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiCard title="Zendingen (transporteur of eigen transport)">
    <template #actions>
      <UiButton v-if="!viaWorkOrder && !cancelled && can('verkooporders.bewerken|inkoop.bewerken')" @click="router.push({ name: 'shipment', params: { id: 'nieuw' }, query: { soort: 'verkoop', order: orderId } })">
        Zending maken
      </UiButton>
    </template>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De zendingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <template v-else-if="shipments">
      <p v-if="shipments.length === 0">
        {{ emptyText }}
      </p>
      <ul
        v-else
        class="sales-shipments"
      >
        <li
          v-for="shipment in shipments"
          :key="shipment.id"
        >
          <RouterLink :to="{ name: 'shipment', params: { id: shipment.id }, query: { soort: 'verkoop' } }">
            {{ shipment.number }}
          </RouterLink>
          <UiPill :tone="salesShipmentTone(shipment.status)">
            {{ SALES_SHIPMENT_STATUS_LABELS[shipment.status] }}
          </UiPill>
          <span>{{ TRANSPORT_MODE_LABELS[shipment.transport_mode] }}</span>
          <span v-if="shipment.planned_on">Levering {{ formatDate(shipment.planned_on) }}</span>
        </li>
      </ul>
    </template>
  </UiCard>
</template>

<style scoped>
.sales-shipments {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 8px;
}

.sales-shipments > li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
</style>
