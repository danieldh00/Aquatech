<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { cancelPriceChange, fetchPriceChanges, type PriceChange } from '@/api/supplierPrices'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'

/**
 * The prices of one supplier that wait for their effective date (ADR 0127), with a button to cancel one. Shows nothing
 * when no price waits.
 */

const props = defineProps<{ supplierId: string }>()

const changes = ref<PriceChange[]>([])
const error = ref<string | null>(null)
const busyId = ref<string | null>(null)

const columns = [
  { key: 'effective_on', label: 'Gaat in op' },
  { key: 'article', label: 'Artikel' },
  { key: 'price', label: 'Inkoopprijs' },
  { key: 'actions', label: '', width: 'small' as const },
]

onMounted(async () => {
  try {
    changes.value = await fetchPriceChanges(props.supplierId)
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})

async function cancel(change: PriceChange): Promise<void> {
  busyId.value = change.id
  error.value = null
  try {
    await cancelPriceChange(change.id)
    changes.value = changes.value.filter((candidate) => candidate.id !== change.id)
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busyId.value = null
  }
}

function formatDay(day: string): string {
  return new Date(`${day}T12:00:00`).toLocaleDateString('nl-NL', { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>

<template>
  <section
    v-if="changes.length > 0 || error"
    class="pending flow"
  >
    <h3 class="subtitle">
      Klaargezette prijzen ({{ changes.length }})
    </h3>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <UiTable
      v-if="changes.length > 0"
      :columns="columns"
      :rows="changes"
      :row-key="(change) => change.id"
      caption="Prijzen die later ingaan"
      empty="Geen klaargezette prijzen."
    >
      <template #cell-effective_on="{ row }">
        {{ formatDay(row.effective_on) }}
      </template>
      <template #cell-article="{ row }">
        {{ row.code }}
        <span class="sub">{{ row.name }}</span>
      </template>
      <template #cell-price="{ row }">
        {{ formatCents(row.current_cost_price_cents) }} → {{ formatCents(row.cost_price_cents) }}
      </template>
      <template #cell-actions="{ row }">
        <UiButton
          variant="ghost"
          :busy="busyId === row.id"
          :aria-label="`Klaargezette prijs van ${row.code} schrappen`"
          @click="cancel(row)"
        >
          Schrappen
        </UiButton>
      </template>
    </UiTable>
  </section>
</template>

<style scoped>
.pending {
  margin-top: 24px;
}

.subtitle {
  margin: 0 0 8px;
  font-size: 1rem;
}

.sub {
  display: block;
  color: var(--color-text-muted);
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}
</style>
