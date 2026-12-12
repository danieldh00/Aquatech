<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { addHours, addMaterial, fetchMyDay, workOrderDate, type MyDay } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { cachedMyDay, flushBookings, isOffline, queuedBookings, rememberMyDay } from '@/offline/werkorders-offline'
import { session } from '@/session'

import './workorders.css'

/**
 * Block Vandaag on the start screen (ADR 0081): the work orders of the signed-in installer for today, with time,
 * address, contact, the work instructions and the number of photos, and the next one when today is empty. Without a
 * connection it shows the last fetched day (ADR 0082); opening it also sends bookings that wait for a connection.
 */
const day = ref<MyDay | null>(null)
const loadError = ref<string | null>(null)
const offlineSince = ref<string | null>(null)

onMounted(async () => {
  const userId = session.user?.id ?? ''
  try {
    day.value = await fetchMyDay()
    if (userId !== '') rememberMyDay(userId, day.value)
  } catch (error) {
    const cached = isOffline(error) && userId !== '' ? cachedMyDay(userId) : null
    if (cached) {
      day.value = cached.value
      offlineSince.value = new Date(cached.at).toLocaleString('nl-NL', { dateStyle: 'short', timeStyle: 'short' })
    } else {
      loadError.value = 'Je werk van vandaag kon niet worden geladen.'
    }
  }
  if (userId !== '' && offlineSince.value === null && queuedBookings(userId).length > 0) {
    await flushBookings(userId, { hours: (workOrderId, input) => addHours(workOrderId, input), material: (workOrderId, input) => addMaterial(workOrderId, input) })
  }
})
</script>

<template>
  <UiCard title="Vandaag">
    <UiAlert
      v-if="offlineSince"
      tone="warning"
    >
      Geen verbinding: dit is je werk zoals het om {{ offlineSince }} was.
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p
      v-else-if="day === null"
      class="wo-sub"
    >
      Laden…
    </p>
    <template v-else>
      <ul
        v-if="day.items.length > 0"
        class="wo-steps"
      >
        <li
          v-for="item in day.items"
          :key="item.id"
          class="wo-today"
        >
          <RouterLink
            :to="{ name: 'workorder', params: { id: item.id } }"
            class="wo-name"
          >
            <template v-if="item.start_time">{{ item.start_time }} · </template>{{ item.number }} · {{ item.title || 'Zonder omschrijving' }}
          </RouterLink>
          <span class="wo-sub">
            <template v-if="item.total_days > 1">Dag {{ item.day_number }} van {{ item.total_days }} · </template>{{ [item.customer_name, item.address].filter(Boolean).join(' · ') }}
          </span>
          <span
            v-if="item.contact || item.phone"
            class="wo-sub"
          >
            {{ item.contact }}<template v-if="item.phone">
              <template v-if="item.contact"> · </template><a :href="`tel:${item.phone}`">{{ item.phone }}</a>
            </template>
          </span>
          <span
            v-if="item.instructions"
            class="wo-sub"
          >{{ item.instructions }}</span>
          <span
            v-if="item.photos > 0"
            class="wo-sub"
          >{{ item.photos }} foto's</span>
        </li>
      </ul>
      <p
        v-else
        class="wo-sub"
      >
        Vandaag staat er niets voor je gepland.<template v-if="day.next">
          Volgende:
          <RouterLink :to="{ name: 'workorder', params: { id: day.next.id } }">
            {{ day.next.number }} op {{ workOrderDate(day.next.planned_date) }}
          </RouterLink>.
        </template>
      </p>
    </template>
  </UiCard>
</template>
