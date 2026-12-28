<script setup lang="ts">
import { defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue'

import { session } from '@/session'

import { anythingQueued, QUEUE_EVENT } from './anything-queued'

/** Place of "Wacht op verbinding" in the shell of the app: the list and the sending load only on a device where something waits. */
const PendingWork = defineAsyncComponent({
  loader: () => import('./PendingWork.vue'),
  // Not fetched yet and no connection: again when there is one, so what waits is still sent.
  onError: (_error, retry) => { window.addEventListener('online', retry, { once: true }) },
})
const queued = ref(anythingQueued())
const onQueued = (): void => { queued.value = true }

onMounted(() => { window.addEventListener(QUEUE_EVENT, onQueued) })
onBeforeUnmount(() => { window.removeEventListener(QUEUE_EVENT, onQueued) })
</script>

<template>
  <PendingWork v-if="queued && session.user !== null" />
</template>
