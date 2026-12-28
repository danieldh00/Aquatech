<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterView, useRoute } from 'vue-router'

import { LazyAppHeader } from './components/LazyAppHeader'
import { anythingQueued, QUEUE_EVENT } from './offline/queue'
import { session } from './session'

const route = useRoute()
/** Beheer screens sit next to the menu column of Beheer; the column loads only when one is opened. */
const BeheerLayout = defineAsyncComponent(() => import('./components/BeheerLayout.vue'))
const inBeheer = computed(() => route.path.startsWith('/beheer/') && route.meta.public !== true)

/** What waits for a connection loads only on a device where something waits (Melding: TAK-0542). */
const PendingWork = defineAsyncComponent(() => import('./offline/PendingWork.vue'))
const queued = ref(anythingQueued())
const onQueued = (): void => { queued.value = true }
onMounted(() => { window.addEventListener(QUEUE_EVENT, onQueued) })
onBeforeUnmount(() => { window.removeEventListener(QUEUE_EVENT, onQueued) })
</script>

<template>
  <LazyAppHeader />
  <main class="app-main">
    <div class="app-content">
      <PendingWork v-if="queued && session.user !== null" />
      <BeheerLayout v-if="inBeheer">
        <RouterView />
      </BeheerLayout>
      <RouterView v-else />
    </div>
  </main>
</template>

<style scoped>
.app-content {
  display: flex;
  flex-direction: column;
  gap: 20px;
  padding: 20px var(--space-page) 32px;
}

@media (max-width: 600px) {
  .app-content {
    padding-top: 16px;
  }
}
</style>
