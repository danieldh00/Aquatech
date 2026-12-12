<script setup lang="ts">
/** Shown on every page until go-live (see the go-live checklist). Removing it is a go-live step. */
</script>

<template>
  <div
    class="dev-banner"
    role="note"
  >
    In ontwikkeling · niet geïndexeerd
  </div>
</template>

<style scoped>
.dev-banner {
  padding: 5px var(--space-page);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
  font-size: 0.75rem;
  text-align: center;
}
</style>
