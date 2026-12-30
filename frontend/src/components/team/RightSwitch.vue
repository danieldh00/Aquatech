<script setup lang="ts">
import UiHelp from '@/components/ui/UiHelp.vue'
import type { Right } from '@/api/team'

/** One right as a switch with its name and explanation; the slot holds a remark under it. */
defineProps<{ right: Right; checked: boolean; disabled?: boolean }>()

const emit = defineEmits<{ change: [on: boolean] }>()
</script>

<template>
  <div class="rs">
    <UiHelp
      v-slot="{ describedBy }"
      :text="right.description"
    >
      <label class="rs-label">
        <input
          type="checkbox"
          :aria-describedby="describedBy"
          role="switch"
          :name="right.key"
          :checked="checked"
          :disabled="disabled"
          @change="emit('change', ($event.target as HTMLInputElement).checked)"
        >
        <b>{{ right.label }}</b>
      </label>
    </UiHelp>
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
  align-items: center;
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

.rs-note {
  padding-left: 50px;
}

.rs-note:empty {
  display: none;
}
</style>
