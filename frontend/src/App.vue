<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import { RouterView, useRoute } from 'vue-router'

import { LazyAppHeader } from './components/LazyAppHeader'

const route = useRoute()
/** Beheer screens sit next to the menu column of Beheer; the column loads only when one is opened. */
const BeheerLayout = defineAsyncComponent(() => import('./components/BeheerLayout.vue'))
/** What waits for a connection (Melding: TAK-0542). */
const PendingHost = defineAsyncComponent(() => import('./offline/PendingHost.vue'))
const inBeheer = computed(() => route.path.startsWith('/beheer/') && route.meta.public !== true)
</script>

<template>
  <LazyAppHeader />
  <main class="app-main">
    <div class="app-content">
      <PendingHost />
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
