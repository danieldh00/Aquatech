<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchKpis, kpiValue, type KpiTile } from '@/api/kpis'
import UiCard from '@/components/ui/UiCard.vue'

/**
 * Block KPI's on the start screen of administrators (ADR 0119): a tile per KPI with its value, an explanation and a link
 * to the screen behind it. What shows comes from the server (the choice in Beheer, the modules that are on and the
 * rights of this user); without tiles, or when they cannot be loaded, the block stays away.
 */
const tiles = ref<KpiTile[]>([])

onMounted(async () => {
  try {
    tiles.value = await fetchKpis()
  } catch {
    // The numbers are a nicety: without a connection the block simply stays away.
    tiles.value = []
  }
})
</script>

<template>
  <UiCard
    v-if="tiles.length > 0"
    title="KPI's"
  >
    <ul class="kpi-grid">
      <li
        v-for="tile in tiles"
        :key="tile.key"
      >
        <RouterLink
          :to="tile.route"
          class="kpi"
          :data-kpi="tile.key"
        >
          <span class="kpi-title">{{ tile.title }}</span>
          <span class="kpi-value">{{ kpiValue(tile) }}</span>
          <span class="kpi-detail">{{ tile.detail }}</span>
        </RouterLink>
      </li>
    </ul>
  </UiCard>
</template>

<style scoped>
.kpi-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr));
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.kpi-grid li {
  display: flex;
}

.kpi {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 4px;
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  color: inherit;
  text-decoration: none;
}

.kpi:hover,
.kpi:focus-visible {
  border-color: var(--color-accent);
}

.kpi-title {
  font-size: 0.875rem;
  color: var(--color-text-muted);
}

.kpi-value {
  font-size: 1.5rem;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.kpi-detail {
  margin-top: auto;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}
</style>
