<script setup lang="ts">
/** Small status label. Tone is also shown by the text, never by colour alone. */
withDefaults(defineProps<{ tone?: 'neutral' | 'success' | 'warning' | 'danger' | 'info' }>(), { tone: 'neutral' })
</script>

<template>
  <span
    class="ui-pill"
    :class="`ui-pill--${tone}`"
  >
    <slot />
  </span>
</template>

<style scoped>
/* Like .pill of the old app: small, light tint, no bold. */
.ui-pill {
  display: inline-block;
  padding: 1px 8px;
  border-radius: 999px;
  background: var(--color-neutral-soft);
  color: var(--color-text-muted);
  font-size: 12px;
  white-space: nowrap;
}

.ui-pill--neutral {
  background: var(--color-neutral-soft);
  color: var(--color-text-muted);
}

.ui-pill--success {
  background: var(--color-ok-soft);
  color: var(--color-ok);
}

.ui-pill--warning {
  background: var(--color-warn-soft);
  color: var(--color-warn-text);
}

.ui-pill--danger {
  background: var(--color-danger-soft);
  color: var(--color-danger);
}

.ui-pill--info {
  background: var(--color-info-soft);
  color: var(--at-navy);
}
</style>
