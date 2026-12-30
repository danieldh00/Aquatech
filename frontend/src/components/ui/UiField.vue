<script setup lang="ts">
import { computed, useId } from 'vue'

import UiHelp from './UiHelp.vue'

/**
 * Label above a control, with an optional explanation, status and error. The caller places its own control via the slot
 * props.
 */
const props = defineProps<{
  label: string
  /** Explanation of the field, behind a "?" next to the label (Melding: TAK-0592). */
  hint?: string
  /** A current or calculated value, or a warning: always visible under the control. */
  status?: string
  error?: string
  required?: boolean
}>()

defineSlots<{
  default(props: { id: string; describedBy: string | undefined; invalid: boolean }): unknown
}>()

const id = useId()
const hintId = `${id}-hint`
const statusId = `${id}-status`
const errorId = `${id}-error`
const invalid = computed(() => Boolean(props.error))
const describedBy = computed(() => {
  const ids = [props.hint ? hintId : '', props.status ? statusId : '', props.error ? errorId : ''].filter(Boolean)
  return ids.length > 0 ? ids.join(' ') : undefined
})
</script>

<template>
  <div class="ui-field">
    <div class="ui-field__head">
      <label
        class="ui-field__label"
        :for="id"
      >
        {{ label }}
        <span
          v-if="required"
          class="ui-field__required"
          aria-hidden="true"
        >*</span>
      </label>
      <UiHelp
        v-if="hint"
        :id="hintId"
        :text="hint"
      />
    </div>
    <slot
      :id="id"
      :described-by="describedBy"
      :invalid="invalid"
    />
    <p
      v-if="status"
      :id="statusId"
      class="ui-field__status"
    >
      {{ status }}
    </p>
    <p
      v-if="error"
      :id="errorId"
      class="ui-field__error"
      role="alert"
    >
      {{ error }}
    </p>
  </div>
</template>

<style scoped>
.ui-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.ui-field__head {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 2px;
}

.ui-field__label {
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--color-text);
}

.ui-field__required {
  margin-left: 2px;
  color: var(--color-danger);
}

.ui-field__status,
.ui-field__error {
  margin: 0;
  font-size: 0.8125rem;
}

.ui-field__status {
  color: var(--color-text-muted);
}

.ui-field__error {
  color: var(--color-danger);
}
</style>
