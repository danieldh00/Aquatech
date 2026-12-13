<script setup lang="ts">
import { ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { convertQuoteToOrder, fetchQuoteOrder, type QuoteOrder } from '@/api/quoteOrders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

/**
 * The webshop order of an accepted quote (ADR 0129): a link to the order, or for an administrator the button that
 * converts the quote. The server refuses next to a work order or an invoice and says why; that text is shown here.
 */

const props = defineProps<{ quoteId: string; accepted: boolean }>()

const order = ref<QuoteOrder | null>(null)
const loaded = ref(false)
const notice = ref<string | null>(null)
const converting = useSubmit()

/** Loads the order; a failure hides the card. */
async function load(): Promise<void> {
  loaded.value = false
  try {
    order.value = await fetchQuoteOrder(props.quoteId)
    loaded.value = true
  } catch {
    order.value = null
  }
}

watch(() => props.quoteId, () => void load(), { immediate: true })

/** Converts the quote and shows how many articles wait for stock. */
async function convert(): Promise<void> {
  notice.value = null
  const result: { waiting: number } = { waiting: 0 }
  const ok = await converting.run(async () => {
    const made = await convertQuoteToOrder(props.quoteId)
    order.value = { id: made.order.id, number: made.order.number, status: made.order.status }
    result.waiting = made.shortages.length
  })
  if (ok) notice.value = result.waiting > 0 ? `${String(result.waiting)} artikel(en) wachten op voorraad (backorder).` : 'Alle artikelen zijn gereserveerd.'
}
</script>

<template>
  <UiCard
    v-if="loaded && (order !== null || (accepted && can('beheer')))"
    title="Bestelling"
  >
    <p v-if="order !== null">
      <RouterLink
        v-if="can('beheer')"
        :to="{ name: 'order', params: { id: order.id } }"
      >
        Bestelling {{ order.number }}
      </RouterLink>
      <span v-else>Bestelling {{ order.number }}</span>
    </p>
    <template v-else>
      <p class="qo-hint">
        Zet de offerte om naar een bestelling op rekening, met dezelfde regels en bedragen.
      </p>
      <UiButton
        variant="primary"
        :busy="converting.busy.value"
        @click="convert"
      >
        Omzetten naar bestelling
      </UiButton>
    </template>
    <UiAlert
      v-if="converting.error.value"
      tone="error"
    >
      {{ converting.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
  </UiCard>
</template>

<style scoped>
.qo-hint {
  color: var(--color-text-muted);
}
</style>
