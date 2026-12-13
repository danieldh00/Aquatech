<script setup lang="ts">
import { MOVEMENT_KINDS, type StockArticle } from '@/api/stock'
import UiCard from '@/components/ui/UiCard.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'
import { formatQuantity } from '@/utils/quantity'

/**
 * The three blocks at the bottom of the old article screen: the purchase price and FIFO layers, the reservations on
 * work orders and the movements of this article. All data comes from the stock line the screen already loaded.
 */

defineProps<{ stock: StockArticle }>()

const kindLabels = new Map<string, string>(MOVEMENT_KINDS.map((kind) => [kind.value, kind.label]))

const layerColumns = [
  { key: 'received_at', label: 'Ontvangen' },
  { key: 'source', label: 'Bron' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'remaining', label: 'Over', align: 'right' as const },
  { key: 'unit_cost_cents', label: 'Inkoopprijs', align: 'right' as const },
]
const reservationColumns = [
  { key: 'owner', label: 'Werkorder of bestelling' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
]
const movementColumns = [
  { key: 'created_at', label: 'Datum' },
  { key: 'kind', label: 'Soort' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'balance', label: 'Stand', align: 'right' as const },
  { key: 'user_name', label: 'Door' },
  { key: 'note', label: 'Opmerking' },
]

function dateTime(value: string): string {
  return new Date(value).toLocaleString('nl-NL', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })
}
</script>

<template>
  <UiCard title="Inkoopprijs en voorraadlagen (FIFO)">
    <p class="muted">
      Elke ontvangst is een eigen partij met de inkoopprijs van dat moment; bij verkoop of verbruik gaat de oudste partij eerst.
      Een nieuwe inkoopprijs leg je vast met een ontvangst hierboven of via Leveranciers.
    </p>
    <UiTable
      :columns="layerColumns"
      :rows="stock.layers"
      :row-key="(layer) => layer.id"
      caption="Voorraadlagen"
      empty="Nog geen voorraadlagen."
    >
      <template #cell-received_at="{ row }">
        {{ dateTime(row.received_at) }}
      </template>
      <template #cell-quantity="{ row }">
        {{ formatQuantity(row.quantity) }}
      </template>
      <template #cell-remaining="{ row }">
        {{ formatQuantity(row.remaining) }}
      </template>
      <template #cell-unit_cost_cents="{ row }">
        {{ row.unit_cost_cents === null ? 'onbekend' : formatCents(row.unit_cost_cents) }}
      </template>
    </UiTable>
  </UiCard>
  <UiCard title="Gereserveerd op werkorders">
    <UiTable
      :columns="reservationColumns"
      :rows="stock.reservations"
      :row-key="(reservation) => reservation.id"
      caption="Reserveringen"
      empty="Niet gereserveerd."
    >
      <template #cell-quantity="{ row }">
        {{ formatQuantity(row.quantity) }}
      </template>
    </UiTable>
  </UiCard>
  <UiCard title="Mutaties">
    <UiTable
      :columns="movementColumns"
      :rows="stock.movements"
      :row-key="(movement) => movement.id"
      caption="Mutaties"
      empty="Nog geen mutaties."
    >
      <template #cell-created_at="{ row }">
        {{ dateTime(row.created_at) }}
      </template>
      <template #cell-kind="{ row }">
        {{ kindLabels.get(row.kind) ?? row.kind }}
      </template>
      <template #cell-quantity="{ row }">
        {{ formatQuantity(row.quantity) }}
      </template>
      <template #cell-balance="{ row }">
        {{ formatQuantity(row.balance) }}
      </template>
    </UiTable>
  </UiCard>
</template>

<style scoped>
.muted {
  margin: 0 0 8px;
  color: var(--color-text-muted);
}
</style>
