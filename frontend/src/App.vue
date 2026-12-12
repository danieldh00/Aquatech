<script setup lang="ts">
import { RouterView } from 'vue-router'

import { LazyAppHeader } from './components/LazyAppHeader'
import DevBanner from './components/DevBanner.vue'
import { session } from './session'
</script>

<template>
  <DevBanner />
  <LazyAppHeader />
  <main
    class="app-main"
    :class="{ 'with-sidebar': session.user }"
  >
    <div class="app-content">
      <RouterView />
    </div>
  </main>
</template>

<style scoped>
.app-content {
  display: flex;
  flex-direction: column;
  gap: 20px;
  max-width: var(--content-max);
  margin: 0 auto;
  padding: 20px var(--space-page) 32px;
}

@media (min-width: 901px) {
  .with-sidebar {
    margin-left: var(--sidebar-width);
  }
}
</style>
