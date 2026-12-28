<script setup lang="ts">
import { ref } from 'vue'
import { RouterLink } from 'vue-router'

import { MOVEMENT_KINDS, setLayerCost, type StockArticle } from '@/api/stock'
import ReservationOwner from '@/components/stock/ReservationOwner.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { formatCents, inputToCents } from '@/utils/money'
import { formatQuantity } from '@/utils/quantity'

/**
 * The three blocks at the bottom of the old article screen: the purchase price and FIFO layers, the reservations on
 * work orders and the movements of this article. All data comes from the stock line the screen already loaded.
 */

const props = defineProps<{ stock: StockArticle }>()
const emit = defineEmits<{ saved: [] }>()

// A layer with an unknown price (or the opening stock) can be priced here; the rest of the stock then recalculates.
const priceDraft = ref<Record<string, string>>({})
const priceError = ref<string | null>(null)
const pricing = useSubmit()

/** True for a layer whose price may still be filled in: unknown, or from the opening stock. */
function priceable(layer: StockArticle['layers'][number]): boolean {
  return layer.unit_cost_cents === null || layer.source === 'beginstand'
}

async function savePrice(layerId: string): Promise<void> {
  priceError.value = null
  const cents = inputToCents(priceDraft.value[layerId] ?? '')
  if (cents === undefined || cents === null) {
    priceError.value = 'Vul een bedrag in, bijvoorbeeld 12,50.'
    return
  }
  const ok = await pricing.run(() => setLayerCost(props.stock.article_id, layerId, cents))
  if (ok) emit('saved')
}

const kindLabels = new Map<string, string>(MOVEMENT_KINDS.map((kind) => [kind.value, kind.label]))

const layerColumns = [
  { key: 'received_at', label: 'Ontvangen' },
  { key: 'source', label: 'Bron' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'remaining', label: 'Over', align: 'right' as const },
  { key: 'unit_cost_cents', label: 'Inkoopprijs', right: 'gegevens.inkoopprijzen', align: 'right' as const },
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
  return new Date(value).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })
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
        <span v-if="!priceable(row)">{{ formatCents(row.unit_cost_cents ?? 0) }}</span>
        <span
          v-else
          class="layer-price"
        >
          <span>{{ row.unit_cost_cents === null ? 'onbekend' : formatCents(row.unit_cost_cents) }}</span>
          <UiInput
            v-model="priceDraft[row.id]"
            :aria-label="`Inkoopprijs invullen voor de partij van ${dateTime(row.received_at)}`"
            placeholder="0,00"
          />
          <UiButton
            :busy="pricing.busy.value"
            @click="savePrice(row.id)"
          >
            Opslaan
          </UiButton>
        </span>
      </template>
    </UiTable>
    <p
      v-if="priceError ?? pricing.error.value"
      class="muted"
    >
      {{ priceError ?? pricing.error.value }}
    </p>
  </UiCard>
  <UiCard title="Gereserveerd">
    <UiTable
      :columns="reservationColumns"
      :rows="stock.reservations"
      :row-key="(reservation) => reservation.id"
      caption="Reserveringen"
      empty="Niet gereserveerd."
    >
      <template #cell-owner="{ row }">
        <ReservationOwner :reservation="row" />
      </template>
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
    <RouterLink
      v-if="can('voorraad.inzien') && stock.movements.length > 0"
      :to="{ name: 'stock-movements', query: { artikel: stock.article_id } }"
    >
      Alle mutaties van dit artikel
    </RouterLink>
  </UiCard>
</template>

<style scoped>
.muted {
  margin: 0 0 8px;
  color: var(--color-text-muted);
}
.layer-price {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: flex-end;
}
</style>
