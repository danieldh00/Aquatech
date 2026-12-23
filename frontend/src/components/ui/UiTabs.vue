<script setup lang="ts" generic="T extends string">
/** Tabs of one page: underlined, like the tab strip of the sales screens. */
defineProps<{ label: string; tabs: readonly (readonly [T, string])[]; current: T }>()
defineEmits<{ choose: [tab: T] }>()
</script>

<template>
  <div
    class="tabs"
    role="tablist"
    :aria-label="label"
  >
    <button
      v-for="[id, text] in tabs"
      :key="id"
      type="button"
      role="tab"
      class="tab"
      :aria-selected="current === id"
      @click="$emit('choose', id)"
    >
      {{ text }}
    </button>
  </div>
</template>

<style scoped>
.tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  border-bottom: 1px solid var(--color-border);
}

.tab {
  min-height: 44px;
  padding: 0 16px;
  border: 0;
  border-bottom: 3px solid transparent;
  background: none;
  color: var(--color-text-muted);
  font: inherit;
  cursor: pointer;
}

.tab:hover {
  color: var(--at-navy);
}

.tab[aria-selected='true'] {
  border-bottom-color: var(--at-green);
  color: var(--at-navy);
  font-weight: 600;
}
</style>
