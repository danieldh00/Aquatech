<script setup lang="ts">
/**
 * A flat section of a screen like the old app: an uppercase muted heading with optional actions on the right and the
 * content directly below, without a card around it.
 */
defineProps<{ title: string }>()
</script>

<template>
  <section class="plain">
    <header class="plain__head">
      <h2 class="plain__title">
        {{ title }}
      </h2>
      <div class="plain__actions">
        <slot name="actions" />
      </div>
    </header>
    <slot />
  </section>
</template>

<style scoped>
.plain {
  display: grid;
  gap: 12px;
}

.plain__head {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: space-between;
}

.plain__title {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.plain__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
