<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { downloadPrePickSlips, fetchPickList, type PickListItem } from '@/api/orderpick'
import { orderMoment, shippingLabel } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, webshopTabs, WEBSHOP_TITLE } from './webshop-tabs'
import { can } from '@/session'
import type { SortState } from '@/components/ui/sort'
import { rowSortField, useListAddress } from '@/composables/useListAddress'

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

/** The orders ticked for the packing slips, the PDF made from them and why it failed. */
const selected = ref<string[]>([])
const slipBusy = ref(false)
const slipError = ref<string | null>(null)
const slipLink = ref<{ url: string; filename: string } | null>(null)

const columns = [
  { key: 'select', label: '' },
  { key: 'number', label: 'Nummer' },
  { key: 'created', label: 'Besteld' },
  { key: 'delivery', label: 'Aflevering' },
  { key: 'lines', label: 'Regels', align: 'right' as const },
  { key: 'pieces', label: 'Stuks', align: 'right' as const },
  { key: 'status', label: 'Status' },
]

const sort = ref<SortState | undefined>(undefined)
useListAddress({ sorteer: rowSortField(sort, () => columns) })

/** The line under the filters: how many orders can be picked now and how many wait for stock. */
const countLine = computed(() => {
  const waiting = items.value.filter((item) => item.waiting_for_stock).length
  return items.value.length === 0 ? '' : `${String(items.value.length - waiting)} te picken · ${String(waiting)} wacht op voorraad`
})

const waitingNumbers = computed(() => items.value.filter((item) => item.waiting_for_stock).map((item) => item.number))

/** Whether this order can get a packing slip here: ready to pick, and not a dropshipping order (its own slip is printed in Orderpick). */
function slipAllowed(item: PickListItem): boolean {
  return !item.waiting_for_stock && !item.dropshipping
}

function toggle(id: string, on: boolean): void {
  selected.value = on ? [...selected.value, id] : selected.value.filter((entry) => entry !== id)
  slipLink.value = null
}

function selectAllReady(): void {
  selected.value = items.value.filter(slipAllowed).map((item) => item.id)
  slipLink.value = null
}

async function makeSlips(): Promise<void> {
  slipBusy.value = true
  slipError.value = null
  try {
    const file = await downloadPrePickSlips(selected.value)
    slipLink.value = { url: URL.createObjectURL(file.blob), filename: file.filename }
    const printedAt = new Date().toISOString()
    items.value = items.value.map((item) => (selected.value.includes(item.id) ? { ...item, slip_printed_at: printedAt } : item))
  } catch (error) {
    slipError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    slipBusy.value = false
  }
}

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
    :items="webshopTabs()"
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
      :disabled="items.every((item) => !slipAllowed(item))"
      @click="selectAllReady"
    >
      Alle klare kiezen
    </UiButton>
    <UiButton
      v-if="can('magazijn.bewerken')"
      variant="primary"
      :disabled="selected.length === 0"
      :busy="slipBusy"
      @click="makeSlips"
    >
      Afdrukken ({{ selected.length }})
    </UiButton>
    <a
      v-if="slipLink"
      class="btn-link"
      :href="slipLink.url"
      :download="slipLink.filename"
      target="_blank"
      rel="noopener"
    >Pakbonnen openen</a>
    <UiButton
      v-if="can('magazijn.inzien')"
      @click="router.push({ name: 'orderpick' })"
    >
      Naar Orderpick
    </UiButton>
    <span class="wo-note">{{ countLine }}</span>
  </div>
  <UiAlert
    v-if="slipError"
    tone="error"
  >
    {{ slipError }}
  </UiAlert>
  <p class="wo-note">
    Nieuwe bestellingen die klaarstaan om te picken (online betaalde alleen als ze betaald zijn), oudste eerst. <i>Afdrukken</i> maakt één PDF met een pakbon per bestelling, met de artikelen gesorteerd op magazijnlocatie. In Orderpick scan je de artikelen en maak je het label per zending; daarna staat de bestelling op <i>Verzonden</i>.
  </p>
  <p
    v-if="waitingNumbers.length > 0"
    class="wo-note"
  >
    Wacht op voorraad: {{ waitingNumbers.join(', ') }}. Zie het tabblad Backorders; een deellevering kan alvast een deel meenemen.
  </p>

  <div :aria-busy="loading ? 'true' : 'false'">
    <UiTable
      v-model:row-sort="sort"
      :columns="columns"
      :rows="items"
      :row-key="(item) => item.id"
      :row-to="(item) => ({ name: 'order', params: { id: item.id } })"
      caption="Te picken"
      :empty="loading ? 'Lijst laden…' : 'Niets te picken: er zijn geen nieuwe bestellingen die klaarstaan.'"
    >
      <template #cell-select="{ row }">
        <input
          type="checkbox"
          :aria-label="`Pakbon van ${row.number}`"
          :checked="selected.includes(row.id)"
          :disabled="!slipAllowed(row)"
          @change="toggle(row.id, ($event.target as HTMLInputElement).checked)"
        >
      </template>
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
          v-if="row.picking === 'in_picking'"
          tone="warning"
        >
          In picking{{ row.picking_by ? ` (${row.picking_by})` : '' }}
        </UiPill>
        <UiPill
          v-else-if="row.waiting_for_stock"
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
        <UiPill
          v-if="row.dropshipping"
          tone="info"
        >
          Dropshipping
        </UiPill>
        <UiPill
          v-if="row.slip_printed_at"
          tone="neutral"
        >
          Pakbon afgedrukt
        </UiPill>
      </template>
    </UiTable>
  </div>
</template>
