<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchOrders, formatDate, STATUS_LABELS, type OrderSummary } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can, moduleOn } from '@/session'
import { statusTone } from '@/views/inkoop/order-status'

/*
 * Open purchase orders in the mobile app (Melding: TAK-0036, screen proposal 2): placed orders first, a tap opens the
 * status buttons, dates and logbook. Concepts stay on the pc screen, where they are made.
 */
const allowed = computed(() => can('pwa.inkoop') && moduleOn('voorraad'))
const orders = ref<OrderSummary[]>([])
const loaded = ref(false)
const failure = ref('')

const placed = computed(() => orders.value.filter((order) => order.status !== 'concept'))

async function load(): Promise<void> {
  try {
    const page = await fetchOrders({ status: 'open', perPage: 100 })
    orders.value = page.data
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  loaded.value = true
}

onMounted(() => {
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Inkooporders
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot inkoop in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="loaded && placed.length === 0"
      class="pwa-muted"
    >
      Geen openstaande inkooporders.
    </p>
    <ul
      v-else
      class="pwa-list"
    >
      <li
        v-for="order in placed"
        :key="order.id"
      >
        <RouterLink
          class="pwa-row"
          :to="{ name: 'pwa-order', params: { id: order.id } }"
        >
          <span class="pwa-row-main">
            <strong>{{ order.number }}</strong>
            <span>{{ order.supplier.name }}</span>
          </span>
          <span class="pwa-row-side">
            <UiPill :tone="statusTone(order.status)">{{ STATUS_LABELS[order.status] }}</UiPill>
            <span class="pwa-muted">Aankomst {{ formatDate(order.expected_on) }}</span>
          </span>
        </RouterLink>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.pwa-title {
  margin: 0;
  font-size: 20px;
}

.pwa-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pwa-row {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  min-height: 56px;
  padding: 10px 12px;
  color: inherit;
  text-decoration: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.pwa-row:focus-visible,
.pwa-row:hover {
  background: var(--color-popup-hover);
}

.pwa-row-main,
.pwa-row-side {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.pwa-row-main span {
  overflow-wrap: anywhere;
}

.pwa-row-side {
  align-items: flex-end;
  flex-shrink: 0;
  text-align: right;
}

.pwa-muted {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}
</style>
