<script setup lang="ts">
import { computed } from 'vue'

import type { ClassQuote } from '@/api/shippingClasses'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { formatCents } from '@/utils/money'

/**
 * The shipping-class cost of a quote or a manual order (Melding: TAK-0080, ADR 0152): which class applies, the amount
 * with the free-shipping threshold and the island surcharge, why delivery is not possible, and "aangepast" when the
 * shipping amount on the document differs from the calculation. "Opnieuw berekenen" puts the calculated amount back.
 */
const props = defineProps<{
  quote: ClassQuote | null
  /** The shipping amount on the document now (cents excl. VAT), or null when there is none. */
  current: number | null
  busy?: boolean
  error?: string | null
}>()
const emit = defineEmits<{ recalculate: [] }>()

/** The amount on the document differs from what the classes give. */
const adjusted = computed(() => props.quote !== null && props.quote.active && props.quote.delivery_possible && props.current !== null && props.current !== props.quote.total_excl_cents)

/** The line that explains the calculated amount. */
const summary = computed(() => {
  const quote = props.quote
  if (quote === null || !quote.active || quote.class === null) return null
  if (!quote.delivery_possible) {
    const articles = quote.blocked_articles.join(', ')
    return quote.blocked_reason === 'eiland'
      ? `Niet te bezorgen op ${quote.island ?? 'de Waddeneilanden'}: ${articles}.`
      : `Alleen afhalen: ${articles} kan niet bezorgd worden.`
  }
  const parts = [`Verzendklasse ${quote.class.name}: ${quote.free ? 'gratis' : formatCents(quote.shipping_excl_cents)}`]
  if (quote.free && quote.free_from_cents !== null) parts.push(`(vanaf ${formatCents(quote.free_from_cents)})`)
  if (!quote.free && quote.remaining_cents !== null) parts.push(`(nog ${formatCents(quote.remaining_cents)} tot gratis verzending)`)
  if (quote.island_surcharge_cents > 0) parts.push(`+ ${formatCents(quote.island_surcharge_cents)} toeslag Waddeneilanden`)
  return `${parts.join(' ')}, excl. btw.`
})
</script>

<template>
  <div class="class-shipping" data-testid="class-shipping">
    <p v-if="error" class="class-shipping__text class-shipping__text--error" role="alert">{{ error }}</p>
    <p v-else-if="summary" class="class-shipping__text">
      {{ summary }}
      <UiPill v-if="adjusted" tone="warning">aangepast</UiPill>
    </p>
    <p v-else-if="quote" class="class-shipping__text">Geen verzendklasse op deze regels.</p>
    <UiButton v-if="quote?.active && quote.delivery_possible" variant="ghost" :busy="busy" @click="emit('recalculate')">Opnieuw berekenen</UiButton>
  </div>
</template>

<style scoped>
.class-shipping {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.75rem;
}

.class-shipping__text {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.class-shipping__text--error {
  color: var(--color-danger);
}
</style>
