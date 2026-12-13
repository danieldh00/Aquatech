<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchPickList, type PickListItem } from '@/api/orderpick'
import { orderMoment, shippingLabel } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, WEBSHOP_TABS, WEBSHOP_TITLE } from './webshop-tabs'

import '../sales/sales.css'
import './web-orders.css'

/**
 * Webshopbestellingen > Te picken: the orders that wait to be picked in the warehouse, oldest first, as the old tab did.
 * The picking itself is in Orderpick (scan, shipment, packing slip and label); this list has no customer data, like
 * the orderpick API.
 */

const router = useRouter()
const items = ref<PickListItem[]>([])
const truncated = ref(false)
const loading = ref(true)
const loadError = ref<string | null>(null)

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'created', label: 'Besteld' },
  { key: 'delivery', label: 'Aflevering' },
  { key: 'lines', label: 'Regels', align: 'right' as const },
  { key: 'pieces', label: 'Stuks', align: 'right' as const },
  { key: 'status', label: 'Status' },
]

/** The line under the filters: how many orders can be picked now and how many wait for stock. */
const countLine = computed(() => {
  const waiting = items.value.filter((item) => item.waiting_for_stock).length
  return items.value.length === 0 ? '' : `${String(items.value.length - waiting)} te picken · ${String(waiting)} wacht op voorraad`
})

const waitingNumbers = computed(() => items.value.filter((item) => item.waiting_for_stock).map((item) => item.number))

onMounted(async () => {
  try {
    const list = await fetchPickList()
    items.value = list.data
    truncated.value = list.truncated
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiPageHeader
    :title="WEBSHOP_TITLE"
    :subtitle="WEBSHOP_SUBTITLE"
  />
  <SalesTabs
    label="Webshopbestellingen"
    current="to-pick"
    :items="WEBSHOP_TABS"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De lijst kon niet worden geladen: {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="truncated"
    tone="info"
  >
    Alleen de oudste bestellingen staan in de lijst.
  </UiAlert>

  <div class="sl-filters">
    <UiButton
      variant="primary"
      @click="router.push({ name: 'orderpick' })"
    >
      Naar Orderpick
    </UiButton>
    <span class="wo-note">{{ countLine }}</span>
  </div>
  <p class="wo-note">
    Nieuwe bestellingen die klaarstaan om te picken (online betaalde alleen als ze betaald zijn), oudste eerst. In Orderpick scan je de artikelen en maak je de pakbon en het label per zending; daarna staat de bestelling op <i>Verzonden</i>.
  </p>
  <p
    v-if="waitingNumbers.length > 0"
    class="wo-note"
  >
    Wacht op voorraad: {{ waitingNumbers.join(', ') }}. Zie het tabblad Backorders; een deellevering kan alvast een deel meenemen.
  </p>

  <div :aria-busy="loading ? 'true' : 'false'">
    <UiTable
      :columns="columns"
      :rows="items"
      :row-key="(item) => item.id"
      caption="Te picken"
      :empty="loading ? 'Lijst laden…' : 'Niets te picken: er zijn geen nieuwe bestellingen die klaarstaan.'"
    >
      <template #cell-number="{ row }">
        <RouterLink :to="{ name: 'order', params: { id: row.id } }">
          {{ row.number }}
        </RouterLink>
      </template>
      <template #cell-created="{ row }">
        {{ orderMoment(row.created_at) }}
      </template>
      <template #cell-delivery="{ row }">
        {{ row.pickup ? 'Ophalen' : shippingLabel(row.shipping_method) }}
      </template>
      <template #cell-lines="{ row }">
        {{ row.line_count }}
      </template>
      <template #cell-pieces="{ row }">
        {{ row.pieces }}
      </template>
      <template #cell-status="{ row }">
        <UiPill
          v-if="row.waiting_for_stock"
          tone="warning"
        >
          Wacht op voorraad
        </UiPill>
        <UiPill
          v-else-if="row.had_shipments"
          tone="info"
        >
          Deels
        </UiPill>
        <UiPill
          v-else
          tone="success"
        >
          Klaar
        </UiPill>
      </template>
    </UiTable>
  </div>
</template>
