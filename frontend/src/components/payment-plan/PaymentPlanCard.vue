<script setup lang="ts">
import { fetchPaymentPlan, type PaymentPlan } from '@/api/payment-plans'
import UiCard from '@/components/ui/UiCard.vue'
import { ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import PaymentPlanStatus from './PaymentPlanStatus.vue'

/** The payment moments of the quote behind a sales order or work order, to read; nothing when there are none. */
const props = defineProps<{ quoteId: string }>()
const plan = ref<PaymentPlan | null>(null)

watch(() => props.quoteId, async (quoteId) => {
  plan.value = null
  // A quote of someone else answers "not found": then this block has nothing to say.
  const found = await fetchPaymentPlan(quoteId).catch(() => null)
  if (quoteId === props.quoteId) plan.value = found
}, { immediate: true })
</script>

<template>
  <UiCard
    v-if="plan"
    title="Betaalmomenten"
  >
    <PaymentPlanStatus :rows="plan.rows" />
    <p>
      <RouterLink :to="{ name: 'quote', params: { id: quoteId } }">
        Wijzigen of een termijn vragen doe je op de offerte
      </RouterLink>
    </p>
  </UiCard>
</template>
