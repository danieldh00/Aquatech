<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watch } from 'vue'
import { RouterLink, useRoute, useRouter, type RouteLocationRaw } from 'vue-router'

import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

import { discardBooking, discardWork, pending, refreshPending, sendPending, userId } from './pending'
import { describeBooking, describeWork } from './pending-text'

/**
 * "Wacht op verbinding": the one list of everything that is still on this device, in the shell above every screen
 * (Melding: TAK-0542). It also sends it. What the server refused stays in view with the reason until it is thrown away,
 * because nobody has a reason to open that work order or count again.
 */
interface Row {
  id: string
  text: string
  number?: string
  to?: RouteLocationRaw
  error?: string
  discard: () => void
}

const route = useRoute()
const router = useRouter()
const workOrderRoute = ['pwa-workorder', 'workorder'].find((name) => router.hasRoute(name))

const rows = computed<Row[]>(() => [
  ...pending.bookings.map((booking) => ({
    id: booking.clientId,
    text: describeBooking(booking),
    number: booking.workOrderNumber,
    to: workOrderRoute === undefined ? undefined : { name: workOrderRoute, params: { id: booking.workOrderId } },
    error: booking.error,
    discard: () => { discardBooking(booking.clientId) },
  })),
  ...pending.work.map((work) => ({ id: work.clientId, text: describeWork(work), error: work.error, discard: () => { discardWork(work.clientId) } })),
])
const refused = computed(() => rows.value.filter((row) => row.error !== undefined))
const waiting = computed(() => rows.value.filter((row) => row.error === undefined))

const send = (): void => { void sendPending() }
const onVisible = (): void => { if (document.visibilityState === 'visible') send() }

onMounted(() => {
  window.addEventListener('online', send)
  document.addEventListener('visibilitychange', onVisible)
})
onBeforeUnmount(() => {
  window.removeEventListener('online', send)
  document.removeEventListener('visibilitychange', onVisible)
})
// Another user on this device has a queue of its own; a phone that never lost its network gets no 'online' event.
watch(userId, () => {
  refreshPending()
  send()
}, { immediate: true })
watch(() => route.fullPath, send)
</script>

<template>
  <UiAlert
    v-if="refused.length > 0"
    tone="error"
  >
    <p class="pending-title">
      Niet verwerkt. Doe dit opnieuw of overleg met kantoor, en gooi het hier daarna weg.
    </p>
    <ul class="pending-list">
      <li
        v-for="row in refused"
        :key="row.id"
      >
        <span>
          <template v-if="row.to"><RouterLink :to="row.to">{{ row.number }}</RouterLink> · </template>{{ row.text }}: {{ row.error }}
        </span>
        <UiButton @click="row.discard">
          Weggooien
        </UiButton>
      </li>
    </ul>
  </UiAlert>
  <UiAlert
    v-if="waiting.length > 0"
    tone="warning"
  >
    <details>
      <summary>Wacht op verbinding: {{ waiting.length }}</summary>
      <p>Dit wordt vanzelf verstuurd.</p>
      <ul class="pending-list">
        <li
          v-for="row in waiting"
          :key="row.id"
        >
          <span><template v-if="row.to"><RouterLink :to="row.to">{{ row.number }}</RouterLink> · </template>{{ row.text }}</span>
        </li>
      </ul>
    </details>
  </UiAlert>
</template>

<style scoped>
.pending-title {
  margin: 0 0 8px;
}

.pending-list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pending-list li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.pending-list span {
  min-width: 0;
  overflow-wrap: anywhere;
}

summary {
  font-weight: 600;
  cursor: pointer;
}

details p {
  margin: 8px 0;
}
</style>
