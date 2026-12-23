<script setup lang="ts">
import type { Instalment } from '@/api/payment-plans'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { formatCents } from '@/utils/money'
import { RouterLink } from 'vue-router'

/** Where each instalment stands, with its invoice; with `mayRequest` the button that prepares the invoice. */
defineProps<{ rows: readonly Instalment[]; mayRequest?: boolean; busy?: boolean }>()
const emit = defineEmits<{ request: [id: string] }>()

const TONES: Record<Instalment['status'], 'neutral' | 'success' | 'warning' | 'info'> = {
  wacht: 'neutral', aan_de_beurt: 'warning', klaargezet: 'warning', aangevraagd: 'info', betaald: 'success', verrekend: 'neutral',
}

function percentage(row: Instalment): string {
  return `${(row.pct_bp / 100).toLocaleString('nl-NL', { maximumFractionDigits: 2 })}%`
}

function day(date: string): string {
  return date.split('-').reverse().join('-')
}
</script>

<template>
  <ol class="plan-status">
    <li
      v-for="(row, index) in rows"
      :key="row.id"
      class="plan-status__row"
    >
      <span class="plan-status__name">
        <b>{{ percentage(row) }} {{ row.moment_name }}</b>
        <template v-if="row.due_on"> ({{ day(row.due_on) }})</template>
        <template v-if="row.description"> · {{ row.description }}</template>
      </span>
      <span class="plan-status__amount">{{ formatCents(row.amount_cents) }}</span>
      <UiPill :tone="TONES[row.status]">
        {{ row.status_label }}
      </UiPill>
      <span
        v-for="invoice in row.invoices"
        :key="invoice.id"
        class="plan-status__invoice"
      >
        <RouterLink :to="{ name: 'invoice', params: { id: invoice.id } }">Factuur {{ invoice.number ?? '(concept)' }}</RouterLink>
        <template v-if="invoice.due_date && row.status === 'aangevraagd'"> · vervalt {{ day(invoice.due_date) }}</template>
        <template v-if="invoice.number && !invoice.sent"> · nog niet gemaild</template>
      </span>
      <UiButton
        v-if="mayRequest && row.can_request"
        variant="secondary"
        :busy="busy"
        :aria-label="`Factuur klaarzetten voor termijn ${index + 1}`"
        @click="emit('request', row.id)"
      >
        Factuur klaarzetten
      </UiButton>
    </li>
  </ol>
</template>

<style scoped>
.plan-status {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.plan-status__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 12px;
  padding-bottom: 10px;
  border-bottom: 1px solid var(--color-border);
}

.plan-status__row:last-child {
  padding-bottom: 0;
  border-bottom: 0;
}

.plan-status__name {
  flex: 1 1 200px;
  min-width: 0;
  overflow-wrap: anywhere;
}

.plan-status__amount {
  font-weight: 600;
}

.plan-status__invoice {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}
</style>
