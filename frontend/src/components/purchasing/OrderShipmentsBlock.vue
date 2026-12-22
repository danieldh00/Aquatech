<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { formatDate } from '@/api/purchasing'
import { fetchOrderShipments, SHIPMENT_STATUS_LABELS, shipmentTone, type OrderShipments } from '@/api/shipments'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can } from '@/session'

/**
 * The shipments an order hangs on and when the goods are expected at the warehouse (Melding: TAK-0033). The button
 * starts a new shipment for this order.
 */

const props = defineProps<{ orderId: string }>()

const router = useRouter()
const result = ref<OrderShipments | null>(null)
const loadError = ref<string | null>(null)

onMounted(async () => {
  try {
    result.value = await fetchOrderShipments(props.orderId)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiCard title="Zendingen">
    <template #actions>
      <UiButton v-if="can('inkoop.bewerken')" @click="router.push({ name: 'shipment', params: { id: 'nieuw' }, query: { order: orderId } })">
        Zending maken
      </UiButton>
    </template>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De zendingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <template v-else-if="result">
      <p
        v-if="result.expected_delivery_on"
        class="expected"
      >
        Verwacht op ons magazijn: <strong>{{ formatDate(result.expected_delivery_on) }}</strong>
      </p>
      <p
        v-if="result.shipments.length === 0"
        class="none"
      >
        Deze order hangt nog aan geen zending.
      </p>
      <ul
        v-else
        class="list"
      >
        <li
          v-for="shipment in result.shipments"
          :key="shipment.id"
        >
          <RouterLink :to="{ name: 'shipment', params: { id: shipment.id } }">
            {{ shipment.number }}
          </RouterLink>
          <UiPill :tone="shipmentTone(shipment.status)">
            {{ SHIPMENT_STATUS_LABELS[shipment.status] }}
          </UiPill>
          <span>{{ shipment.container_number || shipment.bill_of_lading || 'geen container' }}</span>
          <span>Levering: {{ formatDate(shipment.schedule.delivery_on) }}</span>
        </li>
      </ul>
    </template>
  </UiCard>
</template>

<style scoped>
.expected,
.none {
  margin: 0 0 8px;
}

.none {
  color: var(--color-text-muted);
}

.list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.list li {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
}

.list a {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
}
</style>
