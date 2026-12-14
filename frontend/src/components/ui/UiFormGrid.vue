<script setup lang="ts">
/** Form grid: one column on a phone, `columns` columns on wide screens. Children with class `full` span the row. */
withDefaults(defineProps<{ columns?: 1 | 2 | 3 | 4 }>(), { columns: 2 })
</script>

<template>
  <div
    class="ui-form-grid"
    :class="`ui-form-grid--${columns}`"
  >
    <slot />
  </div>
</template>

<style scoped>
.ui-form-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px 16px;
  align-items: start;
}

.ui-form-grid > :deep(.full) {
  grid-column: 1 / -1;
}

@media (min-width: 640px) {
  .ui-form-grid--2,
  .ui-form-grid--3,
  .ui-form-grid--4 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (min-width: 1000px) {
  .ui-form-grid--3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .ui-form-grid--4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
}
</style>
