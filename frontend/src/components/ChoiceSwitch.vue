<script setup lang="ts" generic="T extends string">
/**
 * A small switch between a few versions of the same form, such as Handel and Installatie or the languages of a mail
 * (ADR 0175). `marked` puts a dot on a version, e.g. one that is not saved yet.
 */
defineProps<{ label: string; options: readonly { value: T; label: string }[]; marked?: readonly T[]; markedText?: string }>()
const model = defineModel<T>({ required: true })
</script>

<template>
  <div
    class="switch"
    role="group"
    :aria-label="label"
  >
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      class="choice"
      :aria-pressed="model === option.value"
      @click="model = option.value"
    >
      {{ option.label }}
      <span
        v-if="marked?.includes(option.value)"
        class="mark"
      >{{ markedText ?? 'niet opgeslagen' }}</span>
    </button>
  </div>
</template>

<style scoped>
.switch {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 4px;
  justify-self: start;
  padding: 4px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-column);
}

.choice {
  display: inline-flex;
  gap: 8px;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 16px;
  border: 0;
  border-radius: var(--radius-sm);
  background: none;
  color: var(--color-text);
  font: inherit;
  cursor: pointer;
}

.choice[aria-pressed="true"] {
  background: var(--at-navy);
  color: var(--color-surface);
  font-weight: 600;
}

.mark {
  font-size: 0.75rem;
  font-weight: 400;
}
</style>
