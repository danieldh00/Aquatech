<script setup lang="ts">
import { ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchCustomerOrders, generateCustomerOrders, type CustomerOrder } from '@/api/customerOrders'
import { DELIVERY_LABELS, STATUS_LABELS } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { can } from '@/session'

/**
 * Purchase orders at suppliers for one webshop order (Melding: TAK-0022, ADR 0128). A concept is prepared by
 * itself when the order is placed for articles the supplier delivers; this block shows them, links to each order
 * (where it is approved and mailed) and can prepare them again. Only for users with the right `voorraad`.
 */

const props = defineProps<{ webOrderId: string }>()

const orders = ref<CustomerOrder[] | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const generating = useSubmit()

const columns = [
  { key: 'number', label: 'Inkooporder' },
  { key: 'supplier', label: 'Leverancier' },
  { key: 'status', label: 'Status' },
  { key: 'delivery', label: 'Levering' },
  { key: 'mail', label: 'Gemaild' },
  { key: 'total', label: 'Bedrag', right: 'gegevens.inkoopprijzen', align: 'right' as const },
]

/** Loads the orders; a failure only hides the table, the rest of the page stays. */
async function load(): Promise<void> {
  try {
    orders.value = await fetchCustomerOrders(props.webOrderId)
    loadError.value = null
  } catch {
    orders.value = null
    loadError.value = 'De leveranciersbestellingen konden niet worden geladen.'
  }
}

watch(() => props.webOrderId, () => void load(), { immediate: true })

/** Prepares missing concepts; an existing order is never touched. */
async function generate(): Promise<void> {
  notice.value = null
  const result: { text: string } = { text: '' }
  const ok = await generating.run(async () => {
    const outcome = await generateCustomerOrders(props.webOrderId)
    const parts: string[] = []
    if (outcome.created.length > 0) parts.push(`${String(outcome.created.length)} nieuw klaargezet`)
    if (outcome.existing.length > 0) parts.push(`${String(outcome.existing.length)} bestond al`)
    if (outcome.skipped.length > 0) parts.push(`${String(outcome.skipped.length)} artikel(en) zonder leverancier overgeslagen`)
    result.text = parts.length > 0 ? `${parts.join(', ')}.` : 'Geen artikelen die de leverancier levert.'
  })
  if (!ok) return
  notice.value = result.text
  await load()
}
</script>

<template>
  <UiCard title="Leveranciersbestellingen">
    <template #actions>
      <UiButton
        v-if="can('inkoop.bewerken')"
        :busy="generating.busy.value"
        @click="generate"
      >
        Leveranciersbestelling klaarzetten
      </UiButton>
    </template>
    <UiAlert
      v-if="generating.error.value"
      tone="error"
    >
      {{ generating.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <p
      v-if="loadError"
      class="wo-muted"
    >
      {{ loadError }}
    </p>
    <UiTable
      v-else-if="orders"
      :columns="columns"
      :rows="orders"
      :row-key="(order) => order.id"
      caption="Inkooporders bij leveranciers voor deze bestelling"
      empty="Geen leveranciersbestellingen. Alleen artikelen met 'Laten leveren door leverancier' krijgen er een."
    >
      <template #cell-number="{ row }">
        <RouterLink :to="{ name: 'purchase-order', params: { id: row.id } }">
          {{ row.number }}
        </RouterLink>
      </template>
      <template #cell-supplier="{ row }">
        {{ row.supplier.name }}
      </template>
      <template #cell-status="{ row }">
        {{ STATUS_LABELS[row.status] }}
      </template>
      <template #cell-delivery="{ row }">
        {{ row.delivery ? DELIVERY_LABELS[row.delivery.kind] : '' }}
      </template>
      <template #cell-mail="{ row }">
        {{ row.mail_sent_at ? 'Ja' : 'Nee' }}
      </template>
      <template #cell-total="{ row }">
        {{ formatCents(row.total_cents) }}
      </template>
    </UiTable>
  </UiCard>
</template>
