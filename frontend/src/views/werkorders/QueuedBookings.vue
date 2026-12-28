<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { addHours, addMaterial } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { dropBooking, flushBookings, queuedBookings, type QueuedBooking } from '@/offline/werkorders-offline'
import { session } from '@/session'

import { describeBooking } from './booking-text'

/**
 * Hours and material of this user that are still on the device, on the start screens of the app and the mobile app
 * (Melding: TAK-0534). Opening it sends what waits for a connection; what the server refused stays in view with the
 * reason, because nobody has a reason to open that work order again.
 */
defineProps<{ workOrderRoute: string }>()

const bookings = ref<QueuedBooking[]>([])
const refused = computed(() => bookings.value.filter((booking) => booking.error !== undefined))
const waiting = computed(() => bookings.value.length - refused.value.length)

function read(): void {
  bookings.value = session.user === null ? [] : queuedBookings(session.user.id)
}

async function send(): Promise<void> {
  read()
  if (session.user === null || waiting.value === 0) return
  await flushBookings(session.user.id, { hours: (workOrderId, input) => addHours(workOrderId, input), material: (workOrderId, input) => addMaterial(workOrderId, input) })
  read()
}

function discard(booking: QueuedBooking): void {
  if (session.user !== null) dropBooking(session.user.id, booking.clientId)
  read()
}

const onOnline = (): void => { void send() }
onMounted(() => {
  window.addEventListener('online', onOnline)
  void send()
})
onBeforeUnmount(() => { window.removeEventListener('online', onOnline) })
</script>

<template>
  <UiAlert
    v-if="refused.length > 0"
    tone="error"
  >
    <p class="queued-title">
      Niet geboekt. Boek dit opnieuw of overleg met kantoor, en gooi het hier daarna weg.
    </p>
    <ul class="queued-list">
      <li
        v-for="booking in refused"
        :key="booking.clientId"
      >
        <span>
          <RouterLink :to="{ name: workOrderRoute, params: { id: booking.workOrderId } }">{{ booking.workOrderNumber }}</RouterLink>
          · {{ describeBooking(booking) }}: {{ booking.error }}
        </span>
        <UiButton @click="discard(booking)">
          Weggooien
        </UiButton>
      </li>
    </ul>
  </UiAlert>
  <UiAlert
    v-if="waiting > 0"
    tone="warning"
  >
    {{ waiting === 1 ? '1 boeking wacht' : `${waiting} boekingen wachten` }} op verbinding.
  </UiAlert>
</template>

<style scoped>
.queued-title {
  margin: 0 0 8px;
}

.queued-list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.queued-list li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.queued-list span {
  min-width: 0;
  overflow-wrap: anywhere;
}
</style>
