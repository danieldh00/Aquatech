<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchKpis, kpiValue, type KpiTile } from '@/api/kpis'
import { ofBothParts } from '@/part'

import './dashboard.css'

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
  <section
    v-if="tiles.length > 0"
    class="kpis"
  >
    <h2>KPI's</h2>
    <ul class="kpi-grid">
      <li
        v-for="tile in tiles"
        :key="tile.key"
      >
        <RouterLink
          :to="ofBothParts(tile.route)"
          class="kpi"
          :data-kpi="tile.key"
        >
          <span class="kpi-title">{{ tile.title }}</span>
          <span class="kpi-value">{{ kpiValue(tile) }}</span>
          <span class="kpi-detail">{{ tile.detail }}</span>
        </RouterLink>
      </li>
    </ul>
  </section>
</template>
