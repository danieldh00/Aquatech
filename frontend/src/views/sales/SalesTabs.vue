<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router'

/** The tab strip of a sales screen (like .tabs of the old app). Each tab is a link, so every tab has its own address. */
defineProps<{ label: string; current: string; items: readonly { key: string; label: string; to: RouteLocationRaw }[] }>()
</script>

<template>
  <nav
    class="sales-tabs"
    :aria-label="label"
  >
    <RouterLink
      v-for="item in items"
      :key="item.key"
      class="sales-tab"
      :class="{ 'sales-tab--active': item.key === current }"
      :to="item.to"
      :aria-current="item.key === current ? 'page' : undefined"
    >
      {{ item.label }}
    </RouterLink>
  </nav>
</template>

<style scoped>
.sales-tabs {
  display: flex;
  gap: 4px;
  margin-bottom: 16px;
  border-bottom: 1px solid var(--color-border);
  overflow-x: auto;
}

.sales-tab {
  padding: 10px 16px;
  border-bottom: 3px solid transparent;
  color: var(--color-text-muted);
  text-decoration: none;
  white-space: nowrap;
}

.sales-tab:hover {
  color: var(--at-navy);
}

.sales-tab--active {
  border-bottom-color: var(--at-green);
  color: var(--at-navy);
  font-weight: 600;
}

@media (max-width: 600px) {
  .sales-tabs {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    overflow: visible;
  }

  .sales-tab {
    padding: 10px 8px;
    text-align: center;
    white-space: normal;
    overflow-wrap: anywhere;
  }
}
</style>
