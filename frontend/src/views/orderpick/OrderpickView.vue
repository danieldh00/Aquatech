<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchPickList, pickListPreload, shippingLabel, type PickListItem } from '@/api/orderpick'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'

import OrderpickModes from './OrderpickModes.vue'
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

async function load(fresh: boolean): Promise<void> {
  loading.value = true
  try {
    const list = fresh ? await fetchPickList() : await pickListPreload.take()
    orders.value = list.data
    truncated.value = list.truncated
    loadError.value = null
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void load(false)
})
</script>

<template>
  <OrderpickModes active="pick" />
  <UiPageHeader
    title="Orderpick"
    subtitle="Bestellingen die klaarstaan om te picken, de oudste eerst."
  >
    <template #actions>
      <UiButton
        :busy="loading"
        @click="load(true)"
      >
        Vernieuwen
      </UiButton>
    </template>
  </UiPageHeader>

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
              <span class="op-sub">{{ order.line_count }} {{ order.line_count === 1 ? 'regel' : 'regels' }}, {{ order.pieces }} stuks</span>
            </span>
            <span>
              <UiPill
                v-if="order.waiting_for_stock"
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
</template>
