<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchPickList, fetchPickOrder, pickListPreload, shippingLabel, type PickListItem } from '@/api/orderpick'
import { cachedPickList, cachedPickOrder, isOffline, queuedPickOrderIds, rememberPickList, rememberPickOrder } from '@/offline/orderpick-offline'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPill from '@/components/ui/UiPill.vue'

import { AUTO_REFRESH_MS, inPwa } from '@/pwa/in-pwa'

import OrderpickModes from './OrderpickModes.vue'
import { queueState, userId } from './useOrderpickQueue'
import './orderpick.css'

/**
 * Orderpick (ADR 0055): the webshop orders that can be picked now, oldest first. No prices, no customer details;
 * a tap opens the order to pick.
 */

const orders = ref<PickListItem[]>([])
const truncated = ref(false)
const loading = ref(true)
const loadError = ref<string | null>(null)

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

function moment(iso: string): string {
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? '' : dateFormat.format(date)
}

const offlineSince = ref<string | null>(null)
const PREFETCH = 30
const FRESH_MS = 10 * 60 * 1000

/** Keeps the first orders for offline picking (a hall without reception); silent, one at a time. */
async function prefetch(list: PickListItem[]): Promise<void> {
  const id = userId()
  if (id === '') return
  for (const order of list.slice(0, PREFETCH)) {
    const cached = cachedPickOrder(id, order.id)
    if (cached !== null && Date.now() - new Date(cached.at).getTime() < FRESH_MS) continue
    try {
      rememberPickOrder(id, await fetchPickOrder(order.id))
    } catch {
      return
    }
  }
}

async function load(fresh: boolean): Promise<void> {
  loading.value = true
  try {
    const list = fresh ? await fetchPickList() : await pickListPreload.take()
    orders.value = list.data
    truncated.value = list.truncated
    loadError.value = null
    offlineSince.value = null
    if (userId() !== '') rememberPickList(userId(), list)
    void prefetch(list.data)
  } catch (error) {
    const cached = userId() === '' ? null : cachedPickList(userId())
    if (isOffline(error) && cached !== null) {
      // Orders with a pick that waits to be sent are not offered again.
      const waiting = queuedPickOrderIds(userId())
      orders.value = cached.value.data.filter((order) => !waiting.has(order.id))
      truncated.value = cached.value.truncated
      offlineSince.value = cached.at
      loadError.value = null
    } else {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  } finally {
    loading.value = false
  }
}

function onOnline(): void {
  void load(true)
}

/** In the mobile app: the list refreshes itself every minute and on return to the foreground. */
const appPage = inPwa()
let refreshTimer: number | undefined

function onVisible(): void {
  if (document.visibilityState === 'visible') void load(true)
}

onMounted(() => {
  void load(false)
  window.addEventListener('online', onOnline)
  if (appPage) {
    document.addEventListener('visibilitychange', onVisible)
    refreshTimer = window.setInterval(() => { if (document.visibilityState === 'visible') void load(true) }, AUTO_REFRESH_MS)
  }
})
onBeforeUnmount(() => {
  window.removeEventListener('online', onOnline)
  document.removeEventListener('visibilitychange', onVisible)
  window.clearInterval(refreshTimer)
})
watch(() => queueState.tick, () => { void load(true) })
</script>

<template>
  <div class="op">
    <OrderpickModes active="pick" />
    <div class="op-head">
      <h1>Te picken</h1>
      <!-- The app refreshes the list by itself; only the pc keeps the button. -->
      <UiButton
        v-if="!appPage"
        :busy="loading"
        @click="load(true)"
      >
        Vernieuwen
      </UiButton>
    </div>
    <p class="op-sub op-note">Bestellingen die klaarstaan om te picken, de oudste eerst.</p>

    <div
      class="op-stack"
      :aria-busy="loading ? 'true' : 'false'"
    >
      <UiAlert
        v-if="loadError"
        tone="error"
      >
        De bestellingen konden niet worden geladen: {{ loadError }}
      </UiAlert>
      <UiAlert
        v-if="offlineSince"
        tone="warning"
      >
        Geen verbinding: dit is de lijst van {{ moment(offlineSince) }}. Je kunt de bestellingen hieronder wel picken; het wordt verstuurd zodra er weer verbinding is. Pakbon en label vragen verbinding.
      </UiAlert>
      <UiAlert
        v-if="truncated"
        tone="info"
      >
        Alleen de oudste bestellingen staan in de lijst. Pick die eerst; daarna verschijnen de volgende.
      </UiAlert>

      <UiCard>
        <UiEmpty v-if="!loading && orders.length === 0 && !loadError">
          Er staan geen bestellingen klaar om te picken.
        </UiEmpty>
        <ul
          v-else
          class="op-orders"
        >
          <li
            v-for="order in orders"
            :key="order.id"
          >
            <RouterLink
              class="op-order"
              :to="{ name: 'orderpick-order', params: { id: order.id } }"
            >
              <span>
                <span class="op-strong">{{ order.number }}</span>
                <span class="op-sub">{{ moment(order.created_at) }} · {{ shippingLabel(order.shipping_method) }}</span>
                <span
                  v-if="order.picking === 'in_picking' && order.picking_by"
                  class="op-sub"
                >Collega: {{ order.picking_by }}</span>
                <span class="op-sub">{{ order.line_count }} {{ order.line_count === 1 ? 'regel' : 'regels' }}, {{ order.pieces }} stuks</span>
              </span>
              <span>
                <UiPill
                  v-if="order.picking === 'in_picking'"
                  tone="warning"
                >In picking</UiPill>
                <UiPill
                  v-else-if="order.waiting_for_stock"
                  tone="warning"
                >Wacht op voorraad</UiPill>
                <UiPill
                  v-else-if="order.ready_pieces < order.pieces"
                  tone="info"
                >Deellevering</UiPill>
                <UiPill
                  v-else-if="order.had_shipments"
                  tone="info"
                >Nalevering</UiPill>
                <UiPill
                  v-else
                  tone="success"
                >Klaar</UiPill>
              </span>
            </RouterLink>
          </li>
        </ul>
      </UiCard>
    </div>
  </div>
</template>
