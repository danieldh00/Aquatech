<script setup lang="ts">
/** Button in the house style. Primary is green, danger is red; every variant has a 44px minimum target. */
withDefaults(
  defineProps<{
    variant?: 'primary' | 'secondary' | 'danger' | 'ghost'
    type?: 'button' | 'submit' | 'reset'
    busy?: boolean
    disabled?: boolean
  }>(),
  { variant: 'secondary', type: 'button', busy: false, disabled: false },
)
</script>

<template>
  <button
    class="ui-button"
    :class="`ui-button--${variant}`"
    :type="type"
    :disabled="disabled || busy"
    :aria-busy="busy ? 'true' : undefined"
  >
    <slot />
  </button>
</template>

<style scoped>
.ui-button {
  min-height: var(--target-min);
  min-width: var(--target-min);
  padding: 0 18px;
  border: 1px solid transparent;
  border-radius: var(--radius-sm);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}

.ui-button--primary {
  background: var(--at-green);
  color: var(--color-inverse-text);
}

.ui-button--secondary {
  border-color: var(--color-border-strong);
  background: var(--color-surface);
  color: var(--color-text);
}

.ui-button--danger {
  background: var(--color-danger);
  color: var(--color-inverse-text);
}

.ui-button--ghost {
  background: transparent;
  color: var(--color-accent);
}

.ui-button:hover:not(:disabled) {
  filter: brightness(0.92);
}

.ui-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.ui-button[aria-busy='true'] {
  cursor: wait;
}
</style>
