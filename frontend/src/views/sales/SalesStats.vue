<script setup lang="ts">
/** The row of figure cards above an overview (like .stats of the old app): a big value with a small label under it. */
defineProps<{ items: readonly { value: string; label: string }[] }>()
</script>

<template>
  <div class="sales-stats">
    <div
      v-for="item in items"
      :key="item.label"
      class="sales-stat"
    >
      <b>{{ item.value }}</b>
      <span>{{ item.label }}</span>
    </div>
  </div>
</template>

<style scoped>
.sales-stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: 10px;
  margin: 6px 0 14px;
}

.sales-stat {
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.sales-stat b {
  display: block;
  font-size: 22px;
  color: var(--at-navy);
  overflow-wrap: anywhere;
}

.sales-stat span {
  color: var(--color-text-muted);
  font-size: 13px;
}
</style>
