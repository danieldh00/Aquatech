<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchSupplierLogbook, type TimelineEvent } from '@/api/order-timeline'
import UiAlert from '@/components/ui/UiAlert.vue'

import PurchaseLogbookList from './PurchaseLogbookList.vue'

/**
 * Logbook of a supplier (Melding: TAK-0036): conversations, status buttons, date changes and photos of all its
 * purchase orders and the conversations recorded on the supplier itself, newest first. Every line links to its order.
 */
const props = defineProps<{ supplierId: string }>()

const events = ref<TimelineEvent[] | null>(null)
const failure = ref('')

onMounted(async () => {
  try {
    events.value = (await fetchSupplierLogbook(props.supplierId)).events
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <section
    class="supplier-log"
    aria-label="Logboek"
  >
    <h3>Logboek</h3>
    <UiAlert
      v-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <PurchaseLogbookList
      v-else-if="events"
      :events="events"
      :order-link="(orderId) => ({ name: 'purchase-order', params: { id: orderId } })"
    />
  </section>
</template>

<style scoped>
.supplier-log {
  display: grid;
  gap: 8px;
  margin-top: 16px;
}

.supplier-log h3 {
  margin: 0;
  font-size: 16px;
}
</style>
