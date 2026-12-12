<script setup lang="ts">
/** Card with an optional title (h2) and an actions slot next to it. */
defineProps<{ title?: string }>()

defineSlots<{
  default(): unknown
  actions?(): unknown
}>()
</script>

<template>
  <section class="ui-card">
    <header
      v-if="title || $slots.actions"
      class="ui-card__head"
    >
      <h2
        v-if="title"
        class="ui-card__title"
      >
        {{ title }}
      </h2>
      <div
        v-if="$slots.actions"
        class="ui-card__actions"
      >
        <slot name="actions" />
      </div>
    </header>
    <slot />
  </section>
</template>

<style scoped>
.ui-card {
  min-width: 0;
  padding: 16px 20px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.ui-card__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  margin-bottom: 12px;
}

.ui-card__title {
  margin: 0;
  font-size: 1.125rem;
}

.ui-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
