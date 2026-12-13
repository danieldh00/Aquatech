<script setup lang="ts">
/** A row of figure cards (number above a short label), like the cards on top of the old list screens. */
export interface StatItem {
  readonly value: string | number
  readonly label: string
}

defineProps<{ items: readonly StatItem[]; label?: string }>()
</script>

<template>
  <ul
    class="ui-stats"
    :aria-label="label ?? 'KPI\'s'"
  >
    <li
      v-for="item in items"
      :key="item.label"
      class="ui-stat"
    >
      <span class="ui-stat__value">{{ item.value }}</span>
      <span class="ui-stat__label">{{ item.label }}</span>
    </li>
  </ul>
</template>

<style scoped>
.ui-stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
  gap: 12px;
  margin: 0 0 14px;
  padding: 0;
  list-style: none;
}

.ui-stat {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 14px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.ui-stat__value {
  font-size: 22px;
  font-weight: 700;
  line-height: 1.2;
  color: var(--at-navy);
  overflow-wrap: anywhere;
}

.ui-stat__label {
  font-size: 14px;
  color: var(--color-text-muted);
}
</style>
