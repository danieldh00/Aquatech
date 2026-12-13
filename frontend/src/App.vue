<script setup lang="ts">
import { RouterView } from 'vue-router'

import { LazyAppHeader } from './components/LazyAppHeader'
</script>

<template>
  <LazyAppHeader />
  <main class="app-main">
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

@media (max-width: 600px) {
  .app-content {
    padding-top: 16px;
  }
}
</style>
