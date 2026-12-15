<script setup lang="ts">
import { updating } from '../api/update-notice'
</script>

<template>
  <div
    v-if="updating"
    class="update-notice"
    role="status"
  >
    Er wordt een update geïnstalleerd, even geduld… Je gegevens blijven staan en de pagina herstelt zichzelf.
  </div>
</template>

<style scoped>
.update-notice {
  position: sticky;
  top: 0;
  z-index: 50;
  padding: 10px var(--space-page);
  background: var(--at-teal);
  color: #000;
  text-align: center;
  font-weight: 600;
}
</style>
