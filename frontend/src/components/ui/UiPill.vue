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
.ui-pill {
  display: inline-block;
  padding: 1px 10px;
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--tone) 12%, var(--color-surface));
  color: var(--tone);
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
}

.ui-pill--neutral {
  --tone: var(--color-text-muted);
}

.ui-pill--success {
  --tone: var(--at-green);
}

.ui-pill--warning {
  --tone: var(--color-warning);
  /* Orange on its own tint stays under 4.5:1 (WCAG AA for small text); a touch of the text colour fixes that. */
  color: color-mix(in srgb, var(--tone) 75%, var(--color-text));
}

.ui-pill--danger {
  --tone: var(--color-danger);
}

.ui-pill--info {
  --tone: var(--at-navy);
  background: var(--color-column);
}
</style>
