<script setup lang="ts">
import type { Right } from '@/api/team'

/** One right as a switch with its name and explanation; the slot holds a remark under it. */
defineProps<{ right: Right; checked: boolean; disabled?: boolean }>()

const emit = defineEmits<{ change: [on: boolean] }>()
</script>

<template>
  <div class="rs">
    <label class="rs-label">
      <input
        type="checkbox"
        role="switch"
        :name="right.key"
        :checked="checked"
        :disabled="disabled"
        @change="emit('change', ($event.target as HTMLInputElement).checked)"
      >
      <span>
        <b>{{ right.label }}</b>
        <span class="hint">{{ right.description }}</span>
      </span>
    </label>
    <div class="rs-note">
      <slot />
    </div>
  </div>
</template>

<style scoped>
.rs {
  padding: 10px 0;
}

.rs + .rs {
  border-top: 1px solid var(--color-border);
}

.rs-label {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  cursor: pointer;
}

.rs input {
  position: relative;
  flex: none;
  width: 40px;
  height: 24px;
  margin: 0;
  border-radius: 12px;
  background: var(--color-text-muted);
  appearance: none;
  cursor: inherit;
}

.rs input::after {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background: var(--color-surface);
  content: '';
}

.rs input:checked {
  background: var(--at-green);
}

.rs input:checked::after {
  left: 19px;
}

.rs input:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.rs b,
.rs .hint {
  display: block;
}

.rs .hint {
  font-size: 0.8125rem;
}

.rs-note {
  padding-left: 50px;
}

.rs-note:empty {
  display: none;
}
</style>
