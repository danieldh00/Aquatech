<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchWorkOrders, type WorkOrderItem } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can, moduleOn } from '@/session'
import { flagField, useListAddress } from '@/composables/useListAddress'

import { shortDayLabel } from '../dates'
import { usePwaActions } from '../in-pwa'
import { screenAllowed } from '../pwa-screens'

/*
 * Werkbonnen in the mobile app (Melding: TAK-0036): the open work orders, first those of the signed-in user ("Mijn"),
 * by planned date. A tap opens the werkbon to book hours and material, add photos and the signature, and close it.
 */
const allowed = computed(() => screenAllowed('/werkbonnen', can, moduleOn))
const mine = ref(true)
const orders = ref<WorkOrderItem[]>([])
const loaded = ref(false)
const failure = ref('')

/** Planned first by date, then the ones without a date. */
const sorted = computed(() => [...orders.value].sort((left, right) => (left.planned_date ?? '9999').localeCompare(right.planned_date ?? '9999')))

async function load(): Promise<void> {
  try {
    orders.value = (await fetchWorkOrders({ status: 'open_all', mine: mine.value, perPage: 200 })).data
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De werkbonnen konden niet worden geladen.'
  }
  loaded.value = true
}

useListAddress({ mijn: flagField(mine) }, { load })

usePwaActions(() => [
  { label: mine.value ? 'Alle werkbonnen' : 'Alleen mijn', primary: true, run: () => { mine.value = !mine.value } },
])

onMounted(() => {
  if (allowed.value) void load()
})
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      {{ mine ? 'Mijn werkbonnen' : 'Alle werkbonnen' }}
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot werkbonnen in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="!loaded"
      aria-busy="true"
    >
      Laden…
    </p>
    <UiCard v-else-if="sorted.length === 0">
      <UiEmpty>Geen openstaande werkbonnen.</UiEmpty>
    </UiCard>
    <ul
      v-else
      class="pwa-items"
    >
      <li
        v-for="order in sorted"
        :key="order.id"
      >
        <RouterLink
          class="pwa-item"
          :to="`/werkbonnen/${order.id}`"
        >
          <span class="pwa-item-main">
            <strong>{{ order.customer_name ?? order.title }}</strong>
            <span>{{ order.title }}</span>
            <span
              v-if="order.address"
              class="pwa-muted"
            >{{ order.address }}</span>
          </span>
          <span class="pwa-item-side">
            <UiPill :tone="order.status === 'bezig' ? 'info' : 'neutral'">{{ order.status_label }}</UiPill>
            <span class="pwa-muted">{{ order.planned_date === null ? 'Niet gepland' : shortDayLabel(order.planned_date) }}</span>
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
  gap: 16px;
}
</style>
